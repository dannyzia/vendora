<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Marketplace\Enums\PayoutPaymentMethodsEnum;
use Botble\Marketplace\Enums\WithdrawalStatusEnum;
use Botble\Marketplace\Repositories\Interfaces\WithdrawalInterface;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\PayPal\Services\Gateways\PayPalPaymentService;
use Botble\PayPalPayout\PayPalPayoutsSDK\Payouts\PayoutsGetRequest;
use Botble\PayPalPayout\PayPalPayoutsSDK\Payouts\PayoutsPostRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Throwable;

/**
 * PayPal payouts (D7).
 *
 * Paying a vendor moves money out of the account, so a live payout needs
 * confirm_financial_action=true. The request shape and the status transition
 * are the ones the panel's payout button uses.
 */
class PayPalPayoutAdminController extends PanelController
{
    protected const PERMISSION = 'marketplace.withdrawal.index';

    public function __construct(
        AuditLogger $auditLogger,
        IdempotencyService $idempotency,
        protected WithdrawalInterface $withdrawals,
        protected PayPalPaymentService $payPal,
    ) {
        parent::__construct($auditLogger, $idempotency);
    }

    public function make(Request $request, string $withdrawalId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'withdrawal', (int) $withdrawalId)) {
            return $denied;
        }

        $request->validate([
            'dry_run' => ['nullable', 'boolean'],
            'confirm_financial_action' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'withdrawal', (int) $withdrawalId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $withdrawal = $this->withdrawals->findById($withdrawalId);

        if (! $withdrawal) {
            return $this->reject($request, 'withdrawal', (int) $withdrawalId, 'withdrawal_not_found', sprintf('No withdrawal with id %s.', $withdrawalId), 404, [], $key);
        }

        if ($withdrawal->payment_channel != PayoutPaymentMethodsEnum::PAYPAL) {
            return $this->reject($request, 'withdrawal', (int) $withdrawal->getKey(), 'payout_method_not_accepted', 'That withdrawal is not a PayPal payout.', 422, [], $key);
        }

        $payPalId = Arr::get((array) $withdrawal->bank_info, 'paypal_id');

        if (! $payPalId) {
            return $this->reject($request, 'withdrawal', (int) $withdrawal->getKey(), 'paypal_id_not_set', 'The withdrawal has no PayPal address to pay.', 422, [], $key);
        }

        $amount = round((float) $withdrawal->amount, 2);
        $before = [
            'status' => $withdrawal->status?->getValue(),
            'amount' => $amount,
            'currency' => $withdrawal->currency,
            'paypal_id' => $payPalId,
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'withdrawal', (int) $withdrawal->getKey(), $key, true, $before, ['would_pay' => $amount]);

            return $this->writeResponse(true, $before, ['would_pay' => $amount]);
        }

        if (! $request->boolean('confirm_financial_action', false)) {
            return $this->reject($request, 'withdrawal', (int) $withdrawal->getKey(), 'financial_confirmation_required', 'Sending a payout moves money. Resend with confirm_financial_action=true after a human approved it.', 422, ['required_field' => 'confirm_financial_action'], $key);
        }

        try {
            $client = $this->payPal->getClient();

            $payout = new PayoutsPostRequest;
            $payout->body = [
                'sender_batch_header' => [
                    'email_subject' => 'You have money',
                    'email_message' => 'You received a payout for selling on Vendora.',
                ],
                'items' => [[
                    'recipient_type' => 'EMAIL',
                    'amount' => [
                        'value' => (string) $amount,
                        'currency' => (string) $withdrawal->currency,
                    ],
                    'note' => 'Thanks for selling on our site!',
                    'sender_item_id' => (string) $withdrawal->getKey(),
                    'receiver' => $payPalId,
                ]],
            ];

            do_action('payment_before_making_api_request', PAYPAL_PAYMENT_METHOD_NAME, $payout);

            $result = $client->execute($payout);

            $batchId = $result->result->batch_header->payout_batch_id ?? null;

            if (! $batchId) {
                return $this->reject($request, 'withdrawal', (int) $withdrawal->getKey(), 'payout_not_confirmed', 'PayPal answered without a payout batch id.', 502, [], $key);
            }

            $withdrawal->status = WithdrawalStatusEnum::COMPLETED;
            $withdrawal->transaction_id = $batchId;
            $withdrawal->save();
        } catch (Throwable $exception) {
            return $this->reject($request, 'withdrawal', (int) $withdrawal->getKey(), 'payout_failed', $exception->getMessage(), 502, [], $key);
        }

        $after = ['status' => WithdrawalStatusEnum::COMPLETED, 'batch_id' => $batchId];

        $this->auditSuccess($request, 'withdrawal', (int) $withdrawal->getKey(), $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['batch_id' => $batchId]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function retrieve(Request $request, string $batchId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'withdrawal')) {
            return $denied;
        }

        try {
            $client = $this->payPal->getClient();

            $result = $client->execute(new PayoutsGetRequest($batchId));

            return $this->ok(['payout' => (array) ($result->result ?? [])]);
        } catch (Throwable $exception) {
            return $this->errorResponse('payout_lookup_failed', $exception->getMessage(), 502, ['batch_id' => $batchId]);
        }
    }
}
