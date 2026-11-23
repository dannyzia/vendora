<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\ACL\Models\User;
use Botble\Ecommerce\Enums\OrderHistoryActionEnum;
use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Enums\ShippingStatusEnum;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\OrderHistory;
use Botble\Ecommerce\Models\Shipment;
use Botble\Ecommerce\Models\ShipmentHistory;
use Botble\Ecommerce\Supports\OrderHelper;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\UpdateOrderRequest;
use Botble\McpAdminApi\Http\Requests\UpdateShipmentRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Order status transitions (including the guarded cancellation) and shipment
 * tracking updates.
 *
 * Status changes go through Botble's own OrderHelper so stock restoration,
 * payment cancellation, the completion timestamp and the content events stay
 * exactly the same as in the admin panel. A human has to confirm a cancellation
 * with `confirm_cancel=true` on a live call.
 */
class OrderWriteController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const ORDER_CONTROL_KEYS = [
        'dry_run',
        'confirm_cancel',
        'confirm_large_change',
        'idempotency_key',
    ];

    /**
     * @var string[]
     */
    protected const SHIPMENT_CONTROL_KEYS = ['dry_run', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected OrderHelper $orderHelper,
    ) {}

    public function update(UpdateOrderRequest $request, int $id): JsonResponse
    {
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

        $order = Order::query()->with(['products'])->find($id);

        if (! $order) {
            return $this->reject($request, 'order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::ORDER_CONTROL_KEYS);
        $status = $data['status'] ?? null;
        $confirmOrder = array_key_exists('is_confirmed', $data) ? (bool) $data['is_confirmed'] : null;

        if ($status === null && $confirmOrder === null && ! array_key_exists('private_notes', $data)) {
            return $this->reject(
                $request,
                'order',
                $id,
                'nothing_to_update',
                'Provide at least one of status, is_confirmed or private_notes.',
                422,
                [],
                $key
            );
        }

        if ($status === OrderStatusEnum::CANCELED && ! $request->boolean('confirm_cancel', false)) {
            return $this->reject(
                $request,
                'order',
                $id,
                'cancel_confirmation_required',
                'Cancelling an order restores stock and cancels its payment. Resend with confirm_cancel=true after a human approved the cancellation.',
                422,
                ['current_status' => $order->status?->getValue()],
                $key
            );
        }

        if ($status === OrderStatusEnum::CANCELED && $order->status?->getValue() === OrderStatusEnum::CANCELED) {
            return $this->reject(
                $request,
                'order',
                $id,
                'order_already_canceled',
                'This order is already canceled; stock would be restored twice.',
                409,
                [],
                $key
            );
        }

        $before = $this->snapshot($order);
        $after = $this->plan($before, $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'order', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($order, $data, $status, $confirmOrder, $request): void {
                if ($status === OrderStatusEnum::CANCELED) {
                    $this->orderHelper->cancelOrder(
                        $order,
                        $this->stringOrNull($data['cancellation_reason'] ?? null),
                        $this->stringOrNull($data['cancellation_reason_description'] ?? null)
                    );
                } else {
                    if ($confirmOrder === true) {
                        $this->orderHelper->confirmOrder($order);
                        $order->refresh();
                    }

                    if ($status === OrderStatusEnum::COMPLETED) {
                        $this->orderHelper->setOrderCompleted($order->getKey(), $request, $this->adminId($request) ?? 0);
                        $order->refresh();
                    } elseif ($status !== null && $status !== $order->status?->getValue()) {
                        $order->status = $status;
                        $order->save();

                        OrderHistory::query()->create([
                            'action' => OrderHistoryActionEnum::UPDATE_STATUS,
                            'description' => sprintf('Order status changed to %s via the MCP admin API.', $status),
                            'order_id' => $order->getKey(),
                            'user_id' => $this->adminId($request) ?? 0,
                        ]);
                    }
                }

                if (array_key_exists('private_notes', $data)) {
                    $order->private_notes = $data['private_notes'];
                    $order->save();
                }
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'order',
                $id,
                'order_write_failed',
                'The order could not be updated: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $order->refresh();
        $afterState = $this->snapshot($order);

        $this->auditSuccess($request, 'order', $id, $key, false, $before, $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function shipment(UpdateShipmentRequest $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.shipments.edit', 'shipment', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $order = Order::query()->find($id);

        if (! $order) {
            return $this->reject($request, 'shipment', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::SHIPMENT_CONTROL_KEYS);

        if ($data === []) {
            return $this->reject(
                $request,
                'shipment',
                $id,
                'nothing_to_update',
                'Provide at least one shipment field (status, tracking_id, shipping_company_name, tracking_link, note, date_shipped or estimate_date_shipped).',
                422,
                [],
                $key
            );
        }

        $shipment = $this->findShipment($id);
        $before = $this->shipmentSnapshot($shipment, $id);
        $after = array_merge($before, $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($shipment, $data, $id, $request): void {
                $creating = $shipment === null;

                /** @var Shipment $model */
                $model = $shipment ?? new Shipment(['order_id' => $id]);

                $model->order_id = $id;
                $model->fill($data);

                if (($data['status'] ?? null) === ShippingStatusEnum::DELIVERED && ! $model->date_shipped) {
                    $model->date_shipped = now();
                }

                $model->save();

                ShipmentHistory::query()->create([
                    'action' => $creating
                        ? OrderHistoryActionEnum::CREATE_SHIPMENT
                        : OrderHistoryActionEnum::UPDATE_SHIPPING_STATUS,
                    'description' => $creating
                        ? 'Shipment created via the MCP admin API.'
                        : 'Shipment updated via the MCP admin API.',
                    'shipment_id' => $model->getKey(),
                    'order_id' => $id,
                    'user_id' => $this->adminId($request) ?? 0,
                    'user_type' => User::class,
                ]);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipment',
                $id,
                'shipment_write_failed',
                'The shipment could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $afterState = $this->shipmentSnapshot($this->findShipment($id), $id);

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function findShipment(int $orderId): ?Shipment
    {
        return Shipment::query()
            ->where('order_id', $orderId)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Order $order): array
    {
        return [
            'id' => (int) $order->getKey(),
            'code' => $order->code,
            'status' => $order->status?->getValue(),
            'is_confirmed' => (bool) $order->is_confirmed,
            'is_finished' => (bool) $order->is_finished,
            'amount' => (float) $order->amount,
            'completed_at' => $order->completed_at?->toIso8601String(),
            'cancellation_reason' => $order->cancellation_reason,
            'cancellation_reason_description' => $order->cancellation_reason_description,
            'private_notes' => $order->private_notes,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function plan(array $before, array $data): array
    {
        $after = array_merge($before, Arr::only($data, [
            'status',
            'private_notes',
            'cancellation_reason',
            'cancellation_reason_description',
        ]));

        if (array_key_exists('is_confirmed', $data)) {
            $after['is_confirmed'] = (bool) $data['is_confirmed'];
        }

        return $after;
    }

    /**
     * @return array<string, mixed>
     */
    protected function shipmentSnapshot(?Shipment $shipment, int $orderId): array
    {
        if (! $shipment) {
            return [
                'order_id' => $orderId,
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

    protected function adminId(Request $request): ?int
    {
        $user = $request->user();

        return $user instanceof User ? (int) $user->getKey() : null;
    }

    protected function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
