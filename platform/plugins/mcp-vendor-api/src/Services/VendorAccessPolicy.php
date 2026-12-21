<?php

namespace Botble\McpVendorApi\Services;

use Botble\Ecommerce\Enums\CustomerStatusEnum;
use Botble\Marketplace\Enums\StoreStatusEnum;
use Botble\Marketplace\Enums\SubscriptionStatusEnum;
use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\Marketplace\Models\Vendor;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\Marketplace\Services\VendorSubscriptionService;

/**
 * One answer to "may this vendor use the MCP API right now?".
 *
 * The API middleware, the automatic provisioning hooks and the vendor self-service page
 * all read this class, so a vendor can never be blocked on one surface and allowed on
 * another. It is read-only: enforcement never creates a subscription, a store or a plan.
 */
class VendorAccessPolicy
{
    public function __construct(protected VendorSubscriptionService $subscriptions) {}

    /**
     * @return array{
     *     allowed: bool,
     *     status: int,
     *     code: string|null,
     *     reason: string|null,
     *     message: string|null,
     *     subscription: VendorSubscription|null,
     *     subscription_state: string
     * }
     */
    public function evaluate(Vendor $vendor): array
    {
        if ($vendor->status?->getValue() !== CustomerStatusEnum::ACTIVATED) {
            return $this->deny(
                'vendor_token_required',
                'vendor_inactive',
                'This vendor account is not active.'
            );
        }

        $store = $vendor->store;

        if (! $store) {
            return $this->deny(
                'vendor_store_unavailable',
                'no_store',
                'This vendor does not have a store yet.'
            );
        }

        if ($store->status?->getValue() === StoreStatusEnum::BLOCKED) {
            return $this->deny(
                'vendor_store_unavailable',
                'store_blocked',
                'This store is blocked. Contact the marketplace administrator.'
            );
        }

        $subscription = $this->subscriptionState($vendor);

        if (! $subscription['valid']) {
            return array_merge($this->deny(
                'vendor_subscription_inactive',
                'subscription_'.$subscription['state'],
                $this->subscriptionMessage($subscription['state'])
            ), [
                'subscription' => $subscription['subscription'],
                'subscription_state' => $subscription['state'],
            ]);
        }

        return [
            'allowed' => true,
            'status' => 200,
            'code' => null,
            'reason' => null,
            'message' => null,
            'subscription' => $subscription['subscription'],
            'subscription_state' => $subscription['state'],
        ];
    }

    public function allowed(Vendor $vendor): bool
    {
        return $this->evaluate($vendor)['allowed'];
    }

    /**
     * Subscription mode is the only mode that gates API access; commission mode has no
     * subscription to check and must never lock a vendor out.
     */
    public function subscriptionsRequired(): bool
    {
        if (! config('plugins.mcp-vendor-api.general.automation.require_active_subscription', true)) {
            return false;
        }

        return MarketplaceHelper::hasVendorSubscriptions();
    }

    /**
     * @return array{required: bool, valid: bool, state: string, subscription: VendorSubscription|null}
     */
    public function subscriptionState(Vendor $vendor): array
    {
        if (! $this->subscriptionsRequired()) {
            return [
                'required' => false,
                'valid' => true,
                'state' => 'not_required',
                'subscription' => null,
            ];
        }

        $this->assignFreePlanWhenNeverSubscribed($vendor);

        $active = VendorSubscription::query()
            ->where('customer_id', $vendor->getKey())
            ->where('status', SubscriptionStatusEnum::ACTIVE)
            ->orderByDesc('id')
            ->first();

        if ($active) {
            // Same grace window the vendor panel honours, so the API and the dashboard
            // disagree never.
            if ($active->isPastGracePeriod($this->gracePeriodDays())) {
                return [
                    'required' => true,
                    'valid' => false,
                    'state' => 'expired',
                    'subscription' => $active,
                ];
            }

            return [
                'required' => true,
                'valid' => true,
                'state' => 'active',
                'subscription' => $active,
            ];
        }

        $latest = VendorSubscription::query()
            ->where('customer_id', $vendor->getKey())
            ->orderByDesc('id')
            ->first();

        return [
            'required' => true,
            'valid' => false,
            'state' => $latest?->status?->getValue() ?? 'missing',
            'subscription' => $latest,
        ];
    }

    /**
     * A vendor who has never held a subscription gets the marketplace's free default plan,
     * exactly as the vendor panel does: MarketplaceHelper switches to subscription mode and
     * existing vendors keep working because VendorSubscriptionService::current() assigns the
     * default plan lazily. Reading the table directly here skipped that step, so every vendor
     * created before subscription mode was refused by the API while the dashboard admitted
     * them. Only a vendor with no subscription row at all is seeded: an expired, cancelled or
     * pending subscription keeps its own state and its own refusal.
     */
    protected function assignFreePlanWhenNeverSubscribed(Vendor $vendor): void
    {
        $hasAnySubscription = VendorSubscription::query()
            ->where('customer_id', $vendor->getKey())
            ->exists();

        if ($hasAnySubscription) {
            return;
        }

        // Returns null when the marketplace publishes no default plan; the lookup below then
        // reports subscription_missing as before.
        $this->subscriptions->current($vendor);
    }

    public function gracePeriodDays(): int
    {
        return max(0, (int) MarketplaceHelper::subscriptionGracePeriodDays());
    }

    protected function subscriptionMessage(string $state): string
    {
        return match ($state) {
            'expired' => 'This vendor subscription has expired. Renew a plan to use the MCP API again.',
            'cancelled' => 'This vendor subscription was cancelled. Choose a plan to use the MCP API again.',
            'pending' => 'This vendor subscription is awaiting payment or approval. The MCP API is available once it is active.',
            'rejected' => 'This vendor subscription was rejected. Choose a plan to use the MCP API again.',
            default => 'An active vendor subscription is required to use the MCP API.',
        };
    }

    /**
     * @return array{
     *     allowed: bool,
     *     status: int,
     *     code: string,
     *     reason: string,
     *     message: string,
     *     subscription: VendorSubscription|null,
     *     subscription_state: string
     * }
     */
    protected function deny(string $code, string $reason, string $message): array
    {
        return [
            'allowed' => false,
            'status' => 403,
            'code' => $code,
            'reason' => $reason,
            'message' => $message,
            'subscription' => null,
            'subscription_state' => 'not_required',
        ];
    }
}
