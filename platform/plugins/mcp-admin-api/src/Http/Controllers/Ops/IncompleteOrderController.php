<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\OrderHistory;
use Botble\Ecommerce\Supports\OrderHelper;
use Botble\Payment\Services\CreatePaymentForOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ecommerce → Orders → Incomplete orders.
 *
 * The panel recovers orders that were created but never paid: it lists them,
 * shows the cart the customer left behind, marks one completed with the payment
 * the shop received, and re-sends the recovery email. Marking one completed
 * records a payment, so a live call also needs confirm_financial_action.
 */
class IncompleteOrderController extends OpsController
{
    protected const PERMISSION_READ = 'orders.index';

    protected const PERMISSION_WRITE = 'orders.edit';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'incomplete_order')) {
            return $denied;
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = Order::query()
            ->where('is_finished', false)
            ->with(['user', 'address', 'payment'])
            ->when(! empty($filters['search']), function ($query) use ($filters): void {
                $term = '%'.$filters['search'].'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('code', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhere('customer_email', 'like', $term);
                });
            })
            ->latest('id');

        $total = (clone $query)->count();

        return response()->json([
            'data' => ['orders' => $query->forPage($pagination['page'], $pagination['per_page'])->get()],
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'incomplete_order', $id)) {
            return $denied;
        }

        $order = Order::query()->with(['products', 'user', 'address', 'payment'])->find($id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d.', $id), 404, ['id' => $id]);
        }

        return response()->json([
            'data' => [
                'order' => $order,
                'is_finished' => (bool) $order->is_finished,
            ],
        ]);
    }

    public function markCompleted(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_WRITE, 'incomplete_order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'incomplete_order', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $paymentActive = function_exists('is_plugin_active') && is_plugin_active('payment');

        $validated = $request->validate([
            'payment_method' => [$paymentActive ? 'required' : 'nullable', 'string', 'max:120'],
            'payment_status' => [$paymentActive ? 'required' : 'nullable', 'string', 'max:120'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_financial_action' => ['nullable', 'boolean'],
        ]);

        $order = Order::query()->find($id);

        if (! $order) {
            return $this->reject($request, 'incomplete_order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $before = ['is_finished' => (bool) $order->is_finished];
        $after = [
            'is_finished' => true,
            'payment_method' => $validated['payment_method'] ?? null,
            'payment_status' => $validated['payment_status'] ?? null,
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'incomplete_order', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (! $request->boolean('confirm_financial_action', false)) {
            return $this->reject(
                $request,
                'incomplete_order',
                $id,
                'financial_confirmation_required',
                'Marking an incomplete order completed records its payment. Resend with confirm_financial_action=true after a human approved it.',
                422,
                $after,
                $key
            );
        }

        DB::transaction(function () use ($order, $validated, $paymentActive): void {
            $order->update(['is_finished' => true]);

            if ($paymentActive && ! empty($validated['payment_method'])) {
                app(CreatePaymentForOrderService::class)->execute(
                    $order,
                    $validated['payment_method'],
                    $validated['payment_status'] ?? null,
                    $order->user_id != 0 ? $order->user_id : null,
                    $validated['transaction_id'] ?? null
                );
            }

            OrderHistory::query()->create([
                'order_id' => $order->getKey(),
                'user_id' => (int) (auth()->id() ?? 0),
                'action' => 'MARK_ORDER_AS_COMPLETED',
                'description' => trans('plugins/ecommerce::order.mark_as_completed.history', [
                    'admin' => (string) (auth()->user()?->name ?? 'MCP admin'),
                    'time' => now(),
                ]),
            ]);
        });

        $this->auditSuccess($request, 'incomplete_order', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $order->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function sendRecoverEmail(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_WRITE, 'incomplete_order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'incomplete_order', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $order = Order::query()->with(['user', 'address'])->find($id);

        if (! $order) {
            return $this->reject($request, 'incomplete_order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $email = $validated['email'] ?? $order->user?->email ?: $order->address?->email;

        if (! $email) {
            return $this->reject(
                $request,
                'incomplete_order',
                $id,
                'missing_customer_email',
                'The order has no customer email to send the recovery link to; pass one explicitly.',
                422,
                ['id' => $id],
                $key
            );
        }

        $after = ['email' => $email];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'incomplete_order', $id, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        try {
            $order->dont_show_order_info_in_product_list = true;

            OrderHelper::sendOrderEmail($order, 'order_recover', $email);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'incomplete_order',
                $id,
                'recover_email_failed',
                $exception->getMessage(),
                502,
                $after,
                $key
            );
        }

        $this->auditSuccess($request, 'incomplete_order', $id, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => ['sent' => true, 'email' => $email]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
