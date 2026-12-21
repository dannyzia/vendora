<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Marketplace\Enums\StoreStatusEnum;
use Botble\Marketplace\Models\Vendor;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\Services\VendorMcpAccessSync;
use Botble\McpVendorApi\Services\VendorMcpTokenService;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Token provisioning and revocation follow the vendor's own state: activating a plan,
 * expiring it, cancelling it, blocking the store or deactivating the vendor all happen
 * through model saves, exactly like the vendor panel and the expiry command do them.
 */
class VendorTokenAutomationTest extends TestCase
{
    public function test_activating_a_subscription_provisions_a_token_with_every_scope(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $this->makeSubscription($vendor, ['status' => 'active']);

        $this->assertSame(1, $vendor->tokens()->count());

        $token = $vendor->tokens()->first();

        $this->assertSame('vendor-mcp', $token->name);
        $this->assertNull($token->expires_at);
        $this->assertEqualsCanonicalizing($this->allAbilities(), $token->abilities);
    }

    public function test_activating_the_same_vendor_twice_does_not_duplicate_tokens(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $this->makeSubscription($vendor, ['status' => 'active']);

        $sync = app(VendorMcpAccessSync::class);

        $this->assertSame(VendorMcpAccessSync::KEPT, $sync->sync($vendor));
        $this->assertSame(1, $vendor->tokens()->count());
    }

    public function test_provisioned_token_authenticates_against_the_api(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->enableSubscriptionMode();
        $this->makeSubscription($vendor, ['status' => 'active']);

        $plain = $this->tokenFor($vendor, $this->allAbilities());

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($plain))
            ->assertOk()
            ->assertJsonPath('data.store.id', $store->id)
            ->assertJsonPath('data.vendor.id', $vendor->id);
    }

    public function test_expiring_a_subscription_revokes_every_token(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $subscription = $this->makeSubscription($vendor, ['status' => 'active']);
        $this->assertSame(1, $vendor->tokens()->count());

        $subscription->fill(['status' => 'expired'])->save();

        $this->assertSame(0, $vendor->tokens()->count());
    }

    public function test_cancelling_a_subscription_revokes_every_token(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $subscription = $this->makeSubscription($vendor, ['status' => 'active']);
        $this->assertSame(1, $vendor->tokens()->count());

        $subscription->fill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

        $this->assertSame(0, $vendor->tokens()->count());
    }

    public function test_api_refuses_an_active_subscription_past_its_end_date(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $subscription = $this->makeSubscription($vendor, ['status' => 'active']);

        // Status is still active, but the paid period is over and the grace window is 0.
        $subscription->fill(['ends_at' => now()->subDay()])->save();

        $plain = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($plain))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_subscription_inactive')
            ->assertJsonPath('reason', 'subscription_expired');
    }

    public function test_api_refuses_a_vendor_with_no_subscription_in_subscription_mode(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $plain = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($plain))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_subscription_inactive')
            ->assertJsonPath('reason', 'subscription_missing');
    }

    /**
     * The panel gives a vendor who never held a plan the free default one on first read, so
     * an existing vendor keeps working the moment the marketplace switches to subscription
     * mode. The API gate has to do the same, or every pre-existing vendor is refused by MCP
     * while the dashboard admits them.
     */
    public function test_api_assigns_the_free_default_plan_to_a_vendor_that_never_subscribed(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $plan = $this->makePlan(['name' => 'Free Monthly', 'price' => 0, 'is_default' => true]);

        $plain = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($plain))->assertOk();

        $subscription = VendorSubscription::query()
            ->where('customer_id', $vendor->getKey())
            ->firstOrFail();

        $this->assertSame($plan->getKey(), (int) $subscription->subscription_plan_id);
        $this->assertSame('active', $subscription->status->getValue());
    }

    /**
     * Only a vendor with no subscription row at all is seeded. A vendor whose plan was
     * cancelled keeps their state and their refusal instead of being handed a free plan.
     */
    public function test_api_refuses_a_cancelled_subscription_even_when_a_free_plan_exists(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $this->makePlan(['name' => 'Free Monthly', 'price' => 0, 'is_default' => true]);

        $subscription = $this->makeSubscription($vendor, ['status' => 'cancelled', 'cancelled_at' => now()]);

        $plain = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($plain))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_subscription_inactive')
            ->assertJsonPath('reason', 'subscription_cancelled');

        $this->assertSame(1, VendorSubscription::query()->where('customer_id', $vendor->getKey())->count());
        $this->assertSame($subscription->getKey(), VendorSubscription::query()
            ->where('customer_id', $vendor->getKey())
            ->firstOrFail()
            ->getKey());
    }

    public function test_commission_mode_never_gates_on_a_subscription(): void
    {
        [$vendor] = $this->makeVendor();
        $plain = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($plain))->assertOk();
    }

    public function test_blocking_the_store_revokes_tokens_and_the_api(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->tokenFor($vendor, ['vendor:read']);
        $this->assertSame(1, $vendor->tokens()->count());

        $store->fill(['status' => StoreStatusEnum::BLOCKED])->save();

        $this->assertSame(0, $vendor->tokens()->count());

        $fresh = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/store', $this->authHeaders($fresh))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_store_unavailable')
            ->assertJsonPath('reason', 'store_blocked');
    }

    public function test_deactivating_the_vendor_revokes_tokens(): void
    {
        [$vendor] = $this->makeVendor();
        $this->tokenFor($vendor, ['vendor:read']);

        $this->deactivateVendor($vendor);

        $this->assertSame(0, $vendor->tokens()->count());
    }

    public function test_reconcile_command_repairs_tokens_changed_outside_model_events(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();

        $subscription = $this->makeSubscription($vendor, ['status' => 'active']);
        $this->assertSame(1, $vendor->tokens()->count());

        // A mass update fires no model events — the drift the command exists to repair.
        DB::table('mp_vendor_subscriptions')
            ->where('id', $subscription->getKey())
            ->update(['status' => 'expired']);

        $this->assertSame(1, $vendor->tokens()->count());

        $this->artisan('mcp-vendor:sync-tokens')->assertExitCode(0);

        $this->assertSame(0, $vendor->fresh()->tokens()->count());
    }

    public function test_reconcile_command_provisions_a_missing_token(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();
        $this->makeSubscription($vendor, ['status' => 'active']);

        // Simulate a token lost during a migration or by a manual delete.
        $vendor->tokens()->delete();
        $this->assertSame(0, $vendor->tokens()->count());

        $this->artisan('mcp-vendor:sync-tokens')->assertExitCode(0);

        $this->assertSame(1, $vendor->fresh()->tokens()->count());
    }

    public function test_reconcile_command_dry_run_writes_nothing(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();
        $this->makeSubscription($vendor, ['status' => 'active']);
        $vendor->tokens()->delete();

        $this->artisan('mcp-vendor:sync-tokens', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, $vendor->fresh()->tokens()->count());
    }

    public function test_token_service_scopes_revocation_to_one_vendor(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();

        $this->tokenFor($vendorA);
        $this->tokenFor($vendorB);

        $service = app(VendorMcpTokenService::class);

        $service->revokeAll($vendorA);

        $this->assertSame(0, $vendorA->tokens()->count());
        $this->assertSame(1, $vendorB->tokens()->count());
    }

    public function test_token_service_rejects_unknown_abilities(): void
    {
        [$vendor] = $this->makeVendor();

        $this->expectException(\InvalidArgumentException::class);

        app(VendorMcpTokenService::class)->create($vendor, ['vendor:everything']);
    }

    public function test_suspension_does_not_touch_another_vendors_token(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB, $storeB] = $this->makeVendor();

        $this->tokenFor($vendorA);
        $this->tokenFor($vendorB);

        $storeB->fill(['status' => StoreStatusEnum::BLOCKED])->save();

        $this->assertSame(1, $vendorA->tokens()->count());
        $this->assertSame(0, $vendorB->tokens()->count());
    }
}
