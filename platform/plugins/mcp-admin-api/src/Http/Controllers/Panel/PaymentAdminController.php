<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Payment\Models\Payment;
use Botble\Payment\Models\PaymentLog;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Payments (D7): the transaction table, one transaction, one gateway log, the
 * gateway state and the refund detail.
 *
 * A payment row records money that already moved, so a live status change and
 * a delete both need a confirmation flag on top of the idempotency key. The
 * gateway secret fields are not writable here: the approved exclusion register
 * keeps them out of every tool.
 */
class PaymentAdminController extends PanelController
{
    protected const PERMISSION = 'payments.index';

    protected const ALLOWED_STATUSES = ['pending', 'completed', 'pending', 'refunding', 'refunded', 'failed', 'canceled'];

    public function logs(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment_log')) {
            return $denied;
        }

        $filters = $request->validate([
            'payment_method' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = PaymentLog::query()
            ->when(! empty($filters['payment_method']), fn ($builder) => $builder->where('payment_method', $filters['payment_method']))
            ->latest('id');

        $total = (clone $query)->count();

        return $this->ok([
            'logs' => $query->forPage($pagination['page'], $pagination['per_page'])->get(),
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function showLog(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment_log', $id)) {
            return $denied;
        }

        $log = PaymentLog::query()->find($id);

        if (! $log) {
            return $this->errorResponse('payment_log_not_found', sprintf('No payment log with id %d.', $id), 404, ['id' => $id]);
        }

        return $this->ok(['log' => $log]);
    }

    public function destroyLog(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment_log', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'payment_log', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $log = PaymentLog::query()->find($id);

        if (! $log) {
            return $this->reject($request, 'payment_log', $id, 'payment_log_not_found', sprintf('No payment log with id %d.', $id), 404, [], $key);
        }

        $before = ['id' => $log->getKey(), 'payment_id' => $log->payment_id];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'payment_log', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject($request, 'payment_log', $id, 'delete_confirmation_required', 'Live deletes require confirm_delete=true after a human approved the delete.', 422, ['id' => $id], $key);
        }

        $log->delete();

        $this->auditSuccess($request, 'payment_log', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function transactions(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment')) {
            return $denied;
        }

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:50'],
            'charge_id' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = Payment::query()
            ->when(! empty($filters['status']), fn ($builder) => $builder->where('status', $filters['status']))
            ->when(! empty($filters['charge_id']), fn ($builder) => $builder->where('charge_id', $filters['charge_id']))
            ->latest('id');

        $total = (clone $query)->count();

        return $this->ok([
            'transactions' => $query->forPage($pagination['page'], $pagination['per_page'])->get(),
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function showTransaction(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment', $id)) {
            return $denied;
        }

        $payment = Payment::query()->find($id);

        if (! $payment) {
            return $this->errorResponse('payment_not_found', sprintf('No payment with id %d.', $id), 404, ['id' => $id]);
        }

        return $this->ok([
            'transaction' => $payment,
            'refunds' => Arr::get((array) $payment->metadata, 'refunds', []),
        ]);
    }

    public function updateTransaction(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment', $id)) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'max:50'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_financial_action' => ['nullable', 'boolean'],
        ]);

        if (! in_array($validated['status'], array_unique(self::ALLOWED_STATUSES), true)) {
            return $this->errorResponse('invalid_payment_status', 'That status is not one of the payment statuses.', 422, ['allowed' => array_values(array_unique(self::ALLOWED_STATUSES))]);
        }

        $key = $this->idempotencyKeyOrFail($request, 'payment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $payment = Payment::query()->find($id);

        if (! $payment) {
            return $this->reject($request, 'payment', $id, 'payment_not_found', sprintf('No payment with id %d.', $id), 404, [], $key);
        }

        $before = ['status' => $payment->status];
        $after = ['status' => $validated['status']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'payment', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (! $request->boolean('confirm_financial_action', false)) {
            return $this->reject($request, 'payment', $id, 'financial_confirmation_required', 'Changing a payment status is a financial action. Resend with confirm_financial_action=true after a human approved it.', 422, ['required_field' => 'confirm_financial_action'], $key);
        }

        $payment->status = $validated['status'];
        $payment->save();

        $this->auditSuccess($request, 'payment', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $payment->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroyTransaction(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'payment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $payment = Payment::query()->find($id);

        if (! $payment) {
            return $this->reject($request, 'payment', $id, 'payment_not_found', sprintf('No payment with id %d.', $id), 404, [], $key);
        }

        $before = ['id' => $payment->getKey(), 'charge_id' => $payment->charge_id, 'amount' => $payment->amount, 'status' => $payment->status];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'payment', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false) || ! $request->boolean('confirm_financial_action', false)) {
            return $this->reject($request, 'payment', $id, 'delete_confirmation_required', 'Deleting a payment record removes financial evidence. Resend with confirm_delete=true and confirm_financial_action=true after a human approved it.', 422, ['required_fields' => ['confirm_delete', 'confirm_financial_action']], $key);
        }

        $payment->delete();

        $this->auditSuccess($request, 'payment', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function refundDetail(Request $request, int $id, string $refundId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment', $id)) {
            return $denied;
        }

        $payment = Payment::query()->find($id);

        if (! $payment) {
            return $this->errorResponse('payment_not_found', sprintf('No payment with id %d.', $id), 404, ['id' => $id]);
        }

        $refunds = (array) Arr::get((array) $payment->metadata, 'refunds', []);
        $refund = collect($refunds)->first(fn ($item) => (string) Arr::get($item, '_refund_id') === $refundId);

        if (! $refund) {
            return $this->errorResponse('refund_not_found', sprintf('Payment %d has no refund %s in its metadata.', $id, $refundId), 404, ['id' => $id, 'refund_id' => $refundId]);
        }

        return $this->ok(['refund' => $refund]);
    }

    public function updateMethodStatus(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment_method')) {
            return $denied;
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'payment_method');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $settingKey = 'payment_'.$validated['type'].'_status';
        $before = ['status' => (bool) setting($settingKey)];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'payment_method', null, $key, true, $before, ['status' => false]);

            return $this->writeResponse(true, $before, ['status' => false]);
        }

        $settingStore->set($settingKey, 0)->save();

        $this->auditSuccess($request, 'payment_method', null, $key, false, $before, ['status' => false]);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => ['status' => false], 'data' => ['type' => $validated['type'], 'enabled' => false]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateSortOrder(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'payment_method')) {
            return $denied;
        }

        $validated = $request->validate([
            'order' => ['required', 'array'],
            'order.*' => ['integer', 'min:0', 'max:999'],
            'default_payment_method' => ['nullable', 'string', 'max:50'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'payment_method');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $after = [];
        foreach ($validated['order'] as $type => $order) {
            if (! preg_match('/^[a-z0-9_]+$/', (string) $type)) {
                return $this->reject($request, 'payment_method', null, 'invalid_payment_type', sprintf('[%s] is not a payment method code.', (string) $type), 422, [], $key);
            }

            $after['payment_'.$type.'_sort_order'] = (int) $order;
        }

        if (! empty($validated['default_payment_method'])) {
            $after['default_payment_method'] = $validated['default_payment_method'];
        }

        $before = [];
        foreach (array_keys($after) as $settingKey) {
            $before[$settingKey] = setting($settingKey);
        }

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'payment_method', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        foreach ($after as $settingKey => $value) {
            $settingStore->set($settingKey, $value);
        }

        $settingStore->save();

        $this->auditSuccess($request, 'payment_method', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['written_keys' => array_keys($after)]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
