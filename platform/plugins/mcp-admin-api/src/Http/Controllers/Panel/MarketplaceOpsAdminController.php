<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Marketplace\Enums\WithdrawalStatusEnum;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\VendorInfo;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\Marketplace\Models\VendorSubscriptionInvoice;
use Botble\Marketplace\Models\Withdrawal;
use Botble\Marketplace\Services\GeneratePayoutInvoiceService;
use Botble\Marketplace\Services\GenerateSubscriptionInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Marketplace vendor operations the D9 plan left open: payout and tax profiles,
 * deleting a subscription or a withdrawal, and the two invoice PDFs.
 *
 * The PDFs come back base64 because an MCP tool result cannot be a file
 * download; the byte cap refuses an oversized document instead of truncating it.
 */
class MarketplaceOpsAdminController extends PanelController
{
    protected const MAX_BYTES = 5242880;

    /**
     * POST /marketplaces/stores/update-payout-info/{store}
     */
    public function updatePayoutInfo(Request $request, int $store): JsonResponse
    {
        return $this->updateVendorInfo($request, $store, 'payout');
    }

    /**
     * POST /marketplaces/stores/update-tax-info/{store}
     */
    public function updateTaxInfo(Request $request, int $store): JsonResponse
    {
        return $this->updateVendorInfo($request, $store, 'tax');
    }

    protected function updateVendorInfo(Request $request, int $store, string $kind): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.store.index', 'vendor_info', $store)) {
            return $denied;
        }

        $validated = $request->validate([
            'vendor_info' => ['required', 'array', 'min:1'],
            'vendor_info.*' => ['nullable'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'vendor_info', $store);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $storeModel = Store::query()->with('customer')->find($store);

        if (! $storeModel) {
            return $this->reject($request, 'vendor_info', $store, 'store_not_found', sprintf('No store with id %d.', $store), 404, [], $key);
        }

        $customer = $storeModel->customer;

        if (! $customer) {
            return $this->reject($request, 'vendor_info', $store, 'store_has_no_vendor', 'This store has no vendor account to update.', 422, [], $key);
        }

        $writable = Arr::only($validated['vendor_info'], (new VendorInfo)->getFillable());
        $ignored = array_values(array_diff(array_keys($validated['vendor_info']), array_keys($writable)));

        if ($writable === []) {
            return $this->reject(
                $request,
                'vendor_info',
                $store,
                'no_writable_fields',
                'None of the supplied keys are vendor info fields.',
                422,
                ['ignored_keys' => $ignored],
                $key
            );
        }

        // Read the row directly: the panel reaches it through a model macro the
        // marketplace provider registers, and a second write must not create a
        // duplicate row when that macro is not available.
        $vendorInfo = VendorInfo::query()->where('customer_id', $customer->getKey())->first();
        $before = Arr::only($vendorInfo ? $vendorInfo->getAttributes() : [], array_keys($writable));

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'vendor_info', $store, $key, true, $before, $writable);

            return $this->writeResponse(true, $before, $writable, ['kind' => $kind, 'ignored_keys' => $ignored]);
        }

        if (! $vendorInfo) {
            $vendorInfo = VendorInfo::query()->create(['customer_id' => $customer->getKey()] + $writable);
        } else {
            $vendorInfo->update($writable);
        }

        $after = Arr::only($vendorInfo->refresh()->getAttributes(), array_keys($writable));

        $this->auditSuccess($request, 'vendor_info', $store, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => ['kind' => $kind, 'written_keys' => array_keys($writable), 'ignored_keys' => $ignored],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * DELETE /marketplaces/vendor-subscriptions/{id}
     */
    public function destroySubscription(Request $request, int $subscription): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.index', 'vendor_subscription', $subscription)) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'vendor_subscription', $subscription);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $record = VendorSubscription::query()->find($subscription);

        if (! $record) {
            return $this->reject($request, 'vendor_subscription', $subscription, 'subscription_not_found', sprintf('No vendor subscription with id %d.', $subscription), 404, [], $key);
        }

        $before = [
            'id' => (int) $record->getKey(),
            'customer_id' => $record->customer_id ? (int) $record->customer_id : null,
            'status' => $record->status?->getValue() ?? $record->status,
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'vendor_subscription', $subscription, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'vendor_subscription',
                $subscription,
                'delete_confirmation_required',
                'Deleting a vendor subscription ends a paid plan. Resend with confirm_delete=true after a human approved it.',
                422,
                ['required_field' => 'confirm_delete'],
                $key
            );
        }

        $record->delete();

        $this->auditSuccess($request, 'vendor_subscription', $subscription, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['id' => $subscription, 'deleted' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /marketplaces/vendor-subscriptions/invoices/{invoice}
     */
    public function subscriptionInvoice(Request $request, int $invoice): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.index', 'vendor_subscription_invoice', $invoice)) {
            return $denied;
        }

        $record = VendorSubscriptionInvoice::query()->find($invoice);

        if (! $record) {
            return $this->errorResponse('invoice_not_found', sprintf('No subscription invoice with id %d.', $invoice), 404);
        }

        $service = app(GenerateSubscriptionInvoiceService::class)->invoice($record);

        return $this->pdfPayload('subscription-invoice-'.$record->getKey().'.pdf', $service->download());
    }

    /**
     * DELETE /marketplaces/withdrawals/{id}
     */
    public function destroyWithdrawal(Request $request, int $withdrawal): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.withdrawal.index', 'withdrawal', $withdrawal)) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'withdrawal', $withdrawal);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $record = Withdrawal::query()->find($withdrawal);

        if (! $record) {
            return $this->reject($request, 'withdrawal', $withdrawal, 'withdrawal_not_found', sprintf('No withdrawal with id %d.', $withdrawal), 404, [], $key);
        }

        $before = [
            'id' => (int) $record->getKey(),
            'customer_id' => $record->customer_id ? (int) $record->customer_id : null,
            'amount' => (float) $record->amount,
            'status' => $record->status?->getValue() ?? $record->status,
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'withdrawal', $withdrawal, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'withdrawal',
                $withdrawal,
                'delete_confirmation_required',
                'A withdrawal is a payment record. Resend with confirm_delete=true after a human approved it.',
                422,
                ['required_field' => 'confirm_delete'],
                $key
            );
        }

        $record->delete();

        $this->auditSuccess($request, 'withdrawal', $withdrawal, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['id' => $withdrawal, 'deleted' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /marketplaces/withdrawals/{id}/invoice
     */
    public function withdrawalInvoice(Request $request, int $withdrawal): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.withdrawal.index', 'withdrawal', $withdrawal)) {
            return $denied;
        }

        $record = Withdrawal::query()->with('customer')->find($withdrawal);

        if (! $record) {
            return $this->errorResponse('withdrawal_not_found', sprintf('No withdrawal with id %d.', $withdrawal), 404);
        }

        if ($record->status !== WithdrawalStatusEnum::COMPLETED) {
            return $this->errorResponse(
                'withdrawal_not_completed',
                'The panel only issues a payout invoice for a completed withdrawal.',
                422,
                ['status' => $record->status?->getValue() ?? $record->status]
            );
        }

        $service = app(GeneratePayoutInvoiceService::class)->withdrawal($record);

        return $this->pdfPayload('payout-invoice-'.$record->getKey().'.pdf', $service->download());
    }

    protected function pdfPayload(string $fileName, mixed $response): JsonResponse
    {
        $path = null;

        if ($response instanceof BinaryFileResponse) {
            $path = $response->getFile()->getPathname();
        } elseif (is_string($response) && is_file($response)) {
            $path = $response;
        }

        if ($path === null || ! is_file($path)) {
            return $this->errorResponse(
                'invoice_render_unavailable',
                'The invoice renderer did not return a file the MCP can read. Download it from the panel instead.',
                501
            );
        }

        $size = (int) filesize($path);

        if ($size > self::MAX_BYTES) {
            return $this->errorResponse(
                'invoice_too_large',
                sprintf('The PDF is %d bytes; the MCP returns at most %d bytes.', $size, self::MAX_BYTES),
                413,
                ['bytes' => $size]
            );
        }

        $content = base64_encode((string) file_get_contents($path));

        if (Str::startsWith($path, sys_get_temp_dir())) {
            @unlink($path);
        }

        return $this->ok([
            'file_name' => $fileName,
            'bytes' => $size,
            'encoding' => 'base64',
            'content' => $content,
        ]);
    }
}
