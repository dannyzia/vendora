<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Marketplace\Enums\WithdrawalStatusEnum;
use Botble\Marketplace\Models\Withdrawal;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\UpdateWithdrawalRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Withdrawal status changes.
 *
 * Money movements are never re-implemented here: the Withdrawal model's own
 * `updating` hook restores the vendor balance when a pending/processing
 * withdrawal is canceled or refused, and its terminal states are immutable. The
 * API only enforces the transition table and requires an explicit
 * `confirm_financial_action=true` for the terminal states.
 */
class WithdrawalWriteController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'confirm_financial_action', 'idempotency_key'];

    /**
     * @var string[]
     */
    protected const TERMINAL_STATUSES = [
        WithdrawalStatusEnum::COMPLETED,
        WithdrawalStatusEnum::CANCELED,
        WithdrawalStatusEnum::REFUSED,
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function update(UpdateWithdrawalRequest $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.withdrawal.edit', 'withdrawal', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'withdrawal', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $withdrawal = Withdrawal::query()->find($id);

        if (! $withdrawal) {
            return $this->reject(
                $request,
                'withdrawal',
                $id,
                'withdrawal_not_found',
                sprintf('No withdrawal with id %d.', $id),
                404,
                [],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        if ($data === []) {
            return $this->reject(
                $request,
                'withdrawal',
                $id,
                'nothing_to_update',
                'Provide at least one of status, transaction_id or description.',
                422,
                [],
                $key
            );
        }

        $currentStatus = $withdrawal->status?->getValue();
        $targetStatus = $data['status'] ?? null;

        if ($targetStatus !== null && $targetStatus !== $currentStatus) {
            if (! $withdrawal->canEditStatus()) {
                return $this->reject(
                    $request,
                    'withdrawal',
                    $id,
                    'withdrawal_status_locked',
                    sprintf('A withdrawal in the [%s] status is final.', (string) $currentStatus),
                    409,
                    ['current_status' => $currentStatus],
                    $key
                );
            }

            if (! array_key_exists($targetStatus, $withdrawal->getNextStatuses())) {
                return $this->reject(
                    $request,
                    'withdrawal',
                    $id,
                    'invalid_status_transition',
                    sprintf('A withdrawal cannot move from [%s] to [%s].', (string) $currentStatus, $targetStatus),
                    422,
                    [
                        'current_status' => $currentStatus,
                        'allowed_statuses' => array_keys($withdrawal->getNextStatuses()),
                    ],
                    $key
                );
            }

            if (in_array($targetStatus, self::TERMINAL_STATUSES, true) && ! $request->boolean('confirm_financial_action', false)) {
                return $this->reject(
                    $request,
                    'withdrawal',
                    $id,
                    'financial_confirmation_required',
                    'Moving a withdrawal to completed, canceled or refused moves money. Resend with confirm_financial_action=true after a human approved it.',
                    422,
                    ['current_status' => $currentStatus, 'target_status' => $targetStatus],
                    $key
                );
            }
        }

        $before = $this->snapshot($withdrawal);
        $after = array_merge($before, Arr::except($data, []));

        if ($dryRun) {
            $this->auditSuccess($request, 'withdrawal', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($withdrawal, $data): void {
                $withdrawal->fill(Arr::only($data, ['status', 'transaction_id', 'description']));
                $withdrawal->save();
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'withdrawal',
                $id,
                'withdrawal_write_failed',
                'The withdrawal could not be updated: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $withdrawal->refresh();
        $afterState = $this->snapshot($withdrawal);

        $this->auditSuccess($request, 'withdrawal', $id, $key, false, $before, $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * bank_info and proof images are deliberately never serialized.
     *
     * @return array<string, mixed>
     */
    protected function snapshot(Withdrawal $withdrawal): array
    {
        return [
            'id' => (int) $withdrawal->getKey(),
            'customer_id' => $withdrawal->customer_id !== null ? (int) $withdrawal->customer_id : null,
            'amount' => (float) $withdrawal->amount,
            'fee' => (float) $withdrawal->fee,
            'current_balance' => (float) $withdrawal->current_balance,
            'currency' => $withdrawal->currency,
            'status' => $withdrawal->status?->getValue(),
            'payment_channel' => $withdrawal->payment_channel?->getValue(),
            'transaction_id' => $withdrawal->transaction_id,
            'description' => $withdrawal->description,
        ];
    }
}
