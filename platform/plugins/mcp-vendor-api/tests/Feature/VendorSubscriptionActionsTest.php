<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\Tests\TestCase;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The subscription actions the dashboard offers: buying a plan, the confirmation
 * gates around money, and the auto-renew flag.
 */
class VendorSubscriptionActionsTest extends TestCase
{
    public function test_a_purchase_without_confirmation_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);
        $plan = $this->makePlan(['price' => 0]);

        $this->postJson('/api/v1/vendor-mcp/subscription/checkout', [
            'plan_id' => $plan->getKey(),
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm_purchase');

        $this->assertSame(0, VendorSubscription::query()->count());
    }

    public function test_an_unpublished_plan_cannot_be_bought(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);
        $plan = $this->makePlan(['price' => 0, 'status' => 'draft']);

        $this->postJson('/api/v1/vendor-mcp/subscription/checkout', [
            'plan_id' => $plan->getKey(),
            'confirm_purchase' => true,
        ], $this->authHeaders($token))
            ->assertNotFound()
            ->assertJsonPath('code', 'plan_not_found');
    }

    public function test_a_free_plan_is_activated_immediately(): void
    {
        $this->enableSubscriptionMode();

        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);
        $plan = $this->makePlan(['price' => 0]);

        $this->postJson('/api/v1/vendor-mcp/subscription/checkout', [
            'plan_id' => $plan->getKey(),
            'confirm_purchase' => true,
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.plan_id', (int) $plan->getKey());

        $subscription = VendorSubscription::query()->where('customer_id', $vendor->getKey())->first();

        $this->assertNotNull($subscription);
        $this->assertSame('active', $subscription->status->getValue());
        $this->assertNotNull($subscription->starts_at);
        $this->assertNotNull($subscription->ends_at);
    }

    public function test_auto_renew_is_written_on_the_current_subscription(): void
    {
        $this->enableSubscriptionMode();

        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);
        $subscription = $this->makeSubscription($vendor, ['auto_renew' => false]);

        $this->patchJson('/api/v1/vendor-mcp/subscription/auto-renew', [
            'auto_renew' => true,
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.auto_renew', true);

        $this->assertTrue((bool) $subscription->refresh()->auto_renew);
    }

    public function test_auto_renew_without_an_active_subscription_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/subscription/auto-renew', [
            'auto_renew' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_active_subscription');
    }

    public function test_cancelling_without_a_subscription_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/subscription/cancel', [
            'confirm_cancel' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_active_subscription');
    }

    public function test_cancelling_needs_the_confirmation_flag(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);
        $this->makeSubscription($vendor);

        $this->patchJson('/api/v1/vendor-mcp/subscription/cancel', [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm_cancel');
    }

    public function test_a_read_token_cannot_buy_a_plan(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);
        $plan = $this->makePlan(['price' => 0]);

        $this->postJson('/api/v1/vendor-mcp/subscription/checkout', [
            'plan_id' => $plan->getKey(),
            'confirm_purchase' => true,
        ], $this->authHeaders($token))
            ->assertForbidden();
    }
}
