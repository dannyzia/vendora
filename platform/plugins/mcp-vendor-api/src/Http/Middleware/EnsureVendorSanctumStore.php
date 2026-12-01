<?php

namespace Botble\McpVendorApi\Http\Middleware;

use Botble\Ecommerce\Models\Customer;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Services\VendorAccessPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates the token as an active marketplace vendor and resolves the one
 * store that vendor owns. Both the vendor and the store are bound on the request
 * (and in the container) so no controller ever reads an id from the payload.
 *
 * Access itself is decided by VendorAccessPolicy — vendor status, store status and,
 * in subscription mode, a live subscription, all with the same 403 codes the
 * self-service page shows.
 */
class EnsureVendorSanctumStore
{
    public function __construct(protected VendorAccessPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $vendor = match (true) {
            $user instanceof Vendor => $user,
            $user instanceof Customer && (bool) $user->is_vendor => Vendor::query()->find($user->getKey()),
            default => null,
        };

        if (! $vendor instanceof Vendor) {
            return $this->deny(
                'vendor_token_required',
                'This endpoint requires a marketplace vendor access token.',
                'not_a_vendor'
            );
        }

        $decision = $this->policy->evaluate($vendor);

        if (! $decision['allowed'] && ! $this->mayChooseAPlan($request, $decision)) {
            return $this->deny(
                (string) $decision['code'],
                (string) $decision['message'],
                (string) $decision['reason']
            );
        }

        $store = $vendor->store;

        if (! $store instanceof Store) {
            return $this->deny(
                'vendor_store_unavailable',
                'This vendor does not have a store yet.',
                'no_store'
            );
        }

        $request->attributes->set('vendor', $vendor);
        $request->attributes->set('store', $store);
        $request->attributes->set('vendor_subscription', $decision['subscription']);

        // Downstream controllers resolve the same instances instead of querying by
        // a client-supplied id.
        app()->instance(Vendor::class, $vendor);
        app()->instance(Store::class, $store);

        return $next($request);
    }

    /**
     * A vendor whose only problem is a missing, expired or pending subscription must
     * still be able to reach the subscription tools, or the API could never be used
     * to fix the very thing blocking it. The dashboard allows the same pages without
     * an active plan; every other route stays closed until a plan is live.
     *
     * @param  array<string, mixed>  $decision
     */
    protected function mayChooseAPlan(Request $request, array $decision): bool
    {
        if (! str_starts_with((string) ($decision['reason'] ?? ''), 'subscription_')) {
            return false;
        }

        $name = (string) $request->route()?->getName();

        return str_starts_with($name, 'mcp-vendor-api.subscription.');
    }

    protected function deny(string $code, string $message, string $reason): Response
    {
        return response()->json([
            'message' => $message,
            'code' => $code,
            'reason' => $reason,
        ], 403);
    }
}
