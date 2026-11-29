<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Enums\WithdrawalFeeTypeEnum;
use Botble\Marketplace\Enums\WithdrawalStatusEnum;
use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\Marketplace\Models\VendorInfo;
use Botble\Marketplace\Models\Withdrawal;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Requests\CreateWithdrawalRequest;
use Botble\McpVendorApi\Http\Requests\UpdateWithdrawalRequest;
use Botble\McpVendorApi\Http\Resources\WithdrawalResource;
use Botble\McpVendorApi\Support\CurrencyContext;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Withdrawals are scoped to the authenticated vendor. Creation mirrors Botble's
 * vendor panel: the configured fee is added to the amount, the whole total is
 * deducted from the vendor balance, and the request starts as `pending` so an
 * administrator still approves the payout. No terminal status is reachable here.
 */
class WithdrawalController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function index(Request $request)
    {
        $vendor = VendorContext::vendor($request);

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,processing,completed,canceled,refused'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Withdrawal::query()
            ->where('customer_id', $vendor->getKey());

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $withdrawals = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return WithdrawalResource::collection($withdrawals);
    }

    public function store(CreateWithdrawalRequest $request)
    {
        $vendor = VendorContext::vendor($request);

        // Read the wallet row directly: the `vendorInfo` relation is added at
        // runtime by the marketplace provider, and the wallet must resolve even
        // when only this plugin's routes are booted.
        $vendorInfo = VendorInfo::query()->where('customer_id', $vendor->getKey())->first();

        if (! $vendorInfo) {
            return $this->errorResponse(
                'vendor_wallet_unavailable',
                'This vendor has no wallet yet. Contact the marketplace administrator.',
                422
            );
        }

        $amount = (float) $request->input('amount');
        $fee = $this->fee($amount);
        $total = $amount + $fee;
        $balance = (float) $vendorInfo->balance;
        $minimum = $this->minimumWithdrawal();

        if ($amount < $minimum) {
            return $this->errorResponse(
                'below_minimum_withdrawal',
                sprintf('The minimum withdrawal amount is %s.', number_format($minimum, 2, '.', '')),
                422,
                ['minimum_amount' => $minimum]
            );
        }

        if ($total > $balance) {
            return $this->errorResponse(
                'insufficient_balance',
                'The requested amount plus the withdrawal fee exceeds the available balance.',
                422,
                [
                    'available_balance' => $balance,
                    'amount' => $amount,
                    'fee' => $fee,
                ]
            );
        }

        try {
            $withdrawal = DB::transaction(function () use ($vendor, $vendorInfo, $amount, $fee, $total, $balance, $request): Withdrawal {
                /** @var Withdrawal $withdrawal */
                $withdrawal = Withdrawal::query()->create([
                    'customer_id' => $vendor->getKey(),
                    'fee' => $fee,
                    'amount' => $amount,
                    'current_balance' => $balance,
                    'currency' => CurrencyContext::current(),
                    'description' => $request->input('description'),
                    'payment_channel' => $vendorInfo->payout_payment_method,
                    'status' => WithdrawalStatusEnum::PENDING,
                    'bank_info' => $vendorInfo->bank_info,
                ]);

                $vendorInfo->balance = $balance - $total;
                $vendorInfo->save();

                return $withdrawal;
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('withdrawal_write_failed', 'The withdrawal could not be created: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse((new WithdrawalResource($withdrawal))->resolve($request), 201);
    }

    public function show(Request $request, int $id)
    {
        $vendor = VendorContext::vendor($request);

        $withdrawal = Withdrawal::query()
            ->where('customer_id', $vendor->getKey())
            ->find($id);

        if (! $withdrawal) {
            return $this->errorResponse('withdrawal_not_found', sprintf('No withdrawal with id %d for this vendor.', $id), 404);
        }

        return new WithdrawalResource($withdrawal);
    }

    /**
     * Edit or cancel a request that is still pending, mirroring the vendor panel.
     *
     * Cancelling only marks the request cancelled: the amount stays deducted until
     * an administrator settles the wallet, which is what the dashboard does too.
     * This endpoint never reaches a terminal paid status.
     */
    public function update(UpdateWithdrawalRequest $request, int $id)
    {
        $vendor = VendorContext::vendor($request);

        $withdrawal = Withdrawal::query()
            ->where('customer_id', $vendor->getKey())
            ->find($id);

        if (! $withdrawal) {
            return $this->errorResponse('withdrawal_not_found', sprintf('No withdrawal with id %d for this vendor.', $id), 404);
        }

        if ($withdrawal->status?->getValue() !== WithdrawalStatusEnum::PENDING) {
            return $this->errorResponse(
                'withdrawal_not_pending',
                'Only a pending withdrawal request can be edited or cancelled.',
                422,
                ['withdrawal_id' => (int) $withdrawal->getKey(), 'status' => $withdrawal->status?->getValue()]
            );
        }

        $data = $request->validated();
        $cancel = (bool) ($data['cancel'] ?? false);

        $withdrawal->fill([
            'status' => $cancel ? WithdrawalStatusEnum::CANCELED : WithdrawalStatusEnum::PENDING,
            'description' => $data['description'] ?? $withdrawal->description,
        ]);

        try {
            $withdrawal->save();
        } catch (Throwable $exception) {
            return $this->errorResponse('withdrawal_write_failed', 'The withdrawal could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse((new WithdrawalResource($withdrawal->refresh()))->resolve($request));
    }

    protected function fee(float $amount): float
    {
        try {
            $fee = (float) MarketplaceHelper::getSetting('fee_withdrawal', 0);
            $type = MarketplaceHelper::getSetting('withdrawal_fee_type', WithdrawalFeeTypeEnum::FIXED);
        } catch (Throwable) {
            // A missing marketplace settings store must not block a payout request;
            // the administrator still approves the amount.
            return 0.0;
        }

        return $type === WithdrawalFeeTypeEnum::PERCENTAGE ? $amount * $fee / 100 : $fee;
    }

    protected function minimumWithdrawal(): float
    {
        try {
            return (float) MarketplaceHelper::getMinimumWithdrawalAmount();
        } catch (Throwable) {
            return 0.0;
        }
    }
}
