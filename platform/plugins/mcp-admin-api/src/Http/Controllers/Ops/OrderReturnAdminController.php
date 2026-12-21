<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Enums\OrderReturnStatusEnum;
use Botble\Ecommerce\Facades\OrderReturnHelper;
use Botble\Ecommerce\Models\OrderReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ecommerce → Orders → Order returns.
 *
 * A return is what a customer asked to send back. The panel moves it between
 * statuses through OrderReturnHelper, which restocks the items and writes the
 * return history; the same helper runs here so an MCP status change and a panel
 * status change cannot drift apart. Completing a return restocks products, which
 * is why a live call needs confirm_large_change.
 */
class OrderReturnAdminController extends OpsController
{
    protected const PERMISSION_READ = 'orders.index';

    protected const PERMISSION_WRITE = 'orders.edit';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'order_return')) {
            return $denied;
        }

        $filters = $request->validate([
            'return_status' => ['nullable', Rule::in(OrderReturnStatusEnum::values())],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = OrderReturn::query()
            ->with(['order', 'items'])
            ->when(! empty($filters['return_status']), fn ($query) => $query->where('return_status', $filters['return_status']))
            ->when(! empty($filters['order_id']), fn ($query) => $query->where('order_id', $filters['order_id']))
            ->latest('id');

        $total = (clone $query)->count();

        return response()->json([
            'data' => [
                'order_returns' => $query->forPage($pagination['page'], $pagination['per_page'])->get(),
                'statuses' => OrderReturnStatusEnum::values(),
            ],
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'order_return', $id)) {
            return $denied;
        }

        $orderReturn = OrderReturn::query()->with(['order', 'items', 'histories'])->find($id);

        if (! $orderReturn) {
            return $this->errorResponse('order_return_not_found', sprintf('No order return with id %d.', $id), 404, ['id' => $id]);
        }

        return response()->json(['data' => ['order_return' => $orderReturn]]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_WRITE, 'order_return', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order_return', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'return_status' => ['required', Rule::in(OrderReturnStatusEnum::values())],
            'description' => ['nullable', 'string', 'max:400'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $orderReturn = OrderReturn::query()->find($id);

        if (! $orderReturn) {
            return $this->reject($request, 'order_return', $id, 'order_return_not_found', sprintf('No order return with id %d.', $id), 404, [], $key);
        }

        $current = $orderReturn->return_status?->getValue();

        if (in_array($current, [$validated['return_status'], OrderReturnStatusEnum::CANCELED, OrderReturnStatusEnum::COMPLETED], true)) {
            return $this->reject(
                $request,
                'order_return',
                $id,
                'order_return_status_locked',
                sprintf('The return is already %s; its status cannot change again.', (string) $current),
                422,
                ['return_status' => $current],
                $key
            );
        }

        $before = ['return_status' => $current];
        $after = ['return_status' => $validated['return_status'], 'description' => $validated['description'] ?? null];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'order_return', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (! $request->boolean('confirm_large_change', false)) {
            return $this->reject(
                $request,
                'order_return',
                $id,
                'large_change_confirmation_required',
                'Changing a return restocks the returned items and writes the order history. Resend with confirm_large_change=true after a human approved it.',
                422,
                ['required_field' => 'confirm_large_change'] + $after,
                $key
            );
        }

        [$status, $updated] = OrderReturnHelper::updateReturnOrder($orderReturn, [
            'return_status' => $validated['return_status'],
            'description' => $validated['description'] ?? null,
        ]);

        if (! $status) {
            return $this->reject(
                $request,
                'order_return',
                $id,
                'order_return_update_failed',
                'The return status could not be changed; the panel rejected the same transition.',
                422,
                $after,
                $key
            );
        }

        $this->auditSuccess($request, 'order_return', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $updated->fresh()->load('histories')];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_WRITE, 'order_return', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order_return', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'order_return',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $orderReturn = OrderReturn::query()->find($id);

        if (! $orderReturn) {
            return $this->reject($request, 'order_return', $id, 'order_return_not_found', sprintf('No order return with id %d.', $id), 404, [], $key);
        }

        $before = ['return_status' => $orderReturn->return_status?->getValue(), 'order_id' => $orderReturn->order_id];

        if ($dryRun) {
            $this->auditSuccess($request, 'order_return', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $orderReturn->delete();

        $this->auditSuccess($request, 'order_return', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
