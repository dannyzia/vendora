<?php

namespace Botble\McpVendorApi\Services;

use Botble\Marketplace\Models\Vendor;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies the access policy to a vendor's credentials: provision when the vendor is
 * allowed, revoke when they are not.
 *
 * Called from the model hooks on Vendor, Store and VendorSubscription so every path
 * that changes access — admin activation, payment callback, renewal, expiry, vendor
 * cancellation, store blocking, vendor deactivation — provisions or revokes without
 * anyone running a command. `mcp-vendor:sync-tokens` reconciles rows written by mass
 * updates, which do not fire model events.
 */
class VendorMcpAccessSync
{
    public const PROVISIONED = 'provisioned';

    public const REVOKED = 'revoked';

    public const KEPT = 'kept';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    public function __construct(
        protected VendorAccessPolicy $policy,
        protected VendorMcpTokenService $tokens
    ) {}

    /**
     * @return string one of the class constants; never throws, because it runs inside
     *                someone else's save()
     */
    public function sync(Vendor $vendor): string
    {
        try {
            $decision = $this->policy->evaluate($vendor);

            if (! $decision['allowed']) {
                if (! config('plugins.mcp-vendor-api.general.automation.revoke_on_suspension', true)) {
                    return self::SKIPPED;
                }

                return $this->tokens->revokeAll($vendor) > 0 ? self::REVOKED : self::KEPT;
            }

            if (! config('plugins.mcp-vendor-api.general.automation.auto_provision', true)) {
                return self::SKIPPED;
            }

            return $this->tokens->ensure($vendor) ? self::PROVISIONED : self::KEPT;
        } catch (Throwable $exception) {
            Log::warning('Failed to synchronise vendor MCP credentials', [
                'vendor_id' => $vendor->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return self::FAILED;
        }
    }
}
