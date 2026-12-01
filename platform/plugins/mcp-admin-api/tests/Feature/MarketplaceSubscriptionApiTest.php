<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

// The plugin intentionally has no composer.json, so its test namespace is not
// in Composer's autoload map. Load the test support classes explicitly.
require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Plan B1: subscription plans and the vendor subscription queue through the admin API.
 *
 * The transitions that move money are exercised on their guards only. Approving a real
 * subscription activates it, issues an invoice and notifies the vendor, which needs the
 * Auditor pass promised for P0 paths before it can be claimed as tested.
 */
class MarketplaceSubscriptionApiTest extends TestCase
{
    public function test_listing_plans_requires_the_marketplace_permission(): void
    {
        $staff = $this->makeAdmin(false, ['products.index' => true]);
        $token = $this->tokenFor($staff, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/marketplace/subscription-plans', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_listing_plans_returns_paginated_snapshots(): void
    {
        $this->makePlan(['name' => 'Free Monthly', 'price' => 0, 'is_default' => 1]);
        $this->makePlan(['name' => 'Pro Monthly', 'price' => 1500, 'is_default' => 0]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/subscription-plans', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Free Monthly')
            ->assertJsonPath('data.0.is_free', true)
            ->assertJsonPath('data.0.options.product_limit', -1)
            ->assertJsonPath('data.1.is_free', false);

        $this->assertSame(2, $response->json('meta.total'));
    }

    public function test_plan_write_requires_an_idempotency_key(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans',
            ['name' => 'Starter', 'price' => 0, 'duration_value' => 1, 'duration_unit' => 'month', 'status' => 'published'],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, DB::table('mp_subscription_plans')->count());
    }

    public function test_plan_create_defaults_to_a_dry_run_and_writes_nothing(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans',
            [
                'name' => 'Starter',
                'price' => 0,
                'duration_value' => 1,
                'duration_unit' => 'month',
                'status' => 'published',
                'options' => ['product_limit' => 10, 'commission_percentage' => 5],
            ],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'plan-dry-run'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.name', 'Starter')
            ->assertJsonPath('after.options.product_limit', 10)
            ->assertJsonPath('after.options.commission_percentage', 5);

        $this->assertSame(0, DB::table('mp_subscription_plans')->count());
    }

    public function test_plan_create_live_writes_the_row_and_merges_options(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans',
            [
                'name' => 'Pro Monthly',
                'price' => 1500,
                'duration_value' => 1,
                'duration_unit' => 'month',
                'status' => 'published',
                'dry_run' => false,
                'options' => ['product_limit' => 25],
            ],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'plan-create-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.name', 'Pro Monthly')
            ->assertJsonPath('data.price', 1500)
            ->assertJsonPath('data.options.product_limit', 25)
            // Options absent from the request keep the plan defaults.
            ->assertJsonPath('data.options.commission_percentage', -1);

        $this->assertSame(1, DB::table('mp_subscription_plans')->count());
    }

    public function test_a_paid_plan_can_never_become_the_default(): void
    {
        $planId = $this->makePlan(['name' => 'Pro Monthly', 'price' => 1500, 'is_default' => 0]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        // Stored price is paid, so promoting it without changing the price must fail.
        $this->patchJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans/'.$planId,
            ['is_default' => true, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'default-paid-plan'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'default_plan_must_be_free');

        $this->assertSame(0, (int) DB::table('mp_subscription_plans')->where('id', $planId)->value('is_default'));
    }

    public function test_plan_delete_needs_an_explicit_confirmation(): void
    {
        $planId = $this->makePlan();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:delete', 'mcp:write']);

        $this->deleteJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans/'.$planId,
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'plan-delete-unconfirmed'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('mp_subscription_plans')->count());

        $this->deleteJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans/'.$planId,
            ['dry_run' => false, 'confirm_delete' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'plan-delete-confirmed'])
        )
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('mp_subscription_plans')->count());
    }

    public function test_listing_subscriptions_returns_vendor_and_plan_names(): void
    {
        $planId = $this->makePlan(['name' => 'Free Monthly']);
        $this->makeSubscription($planId, 'active');

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions?status=active',
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.plan_name', 'Free Monthly')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_approving_a_non_pending_subscription_is_refused(): void
    {
        $planId = $this->makePlan();
        $subscriptionId = $this->makeSubscription($planId, 'cancelled');

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions/'.$subscriptionId.'/approve',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'approve-cancelled'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'subscription_not_pending');

        $this->assertSame('cancelled', (string) DB::table('mp_vendor_subscriptions')->where('id', $subscriptionId)->value('status'));
    }

    public function test_a_pending_approval_dry_run_changes_nothing(): void
    {
        $planId = $this->makePlan();
        $subscriptionId = $this->makeSubscription($planId, 'pending');

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions/'.$subscriptionId.'/approve',
            [],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'approve-dry-run'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('action', 'approved')
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame('pending', (string) DB::table('mp_vendor_subscriptions')->where('id', $subscriptionId)->value('status'));
    }

    public function test_rejecting_requires_a_reason(): void
    {
        $planId = $this->makePlan();
        $subscriptionId = $this->makeSubscription($planId, 'pending');

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions/'.$subscriptionId.'/reject',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'reject-no-reason'])
        )
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'reason'));
    }

    public function test_a_lifetime_subscription_cannot_be_extended(): void
    {
        $planId = $this->makePlan(['duration_unit' => 'lifetime']);
        $subscriptionId = $this->makeSubscription($planId, 'active', [
            'starts_at' => now()->subMonth(),
            'ends_at' => null,
        ]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions/'.$subscriptionId.'/extend',
            ['days' => 30, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'extend-lifetime'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'lifetime_subscription');
    }

    public function test_extending_a_terminable_subscription_previews_the_new_end_date(): void
    {
        $planId = $this->makePlan();
        $endsAt = now()->addDays(10);
        $subscriptionId = $this->makeSubscription($planId, 'active', [
            'starts_at' => now()->subMonth(),
            'ends_at' => $endsAt,
        ]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions/'.$subscriptionId.'/extend',
            ['days' => 30],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'extend-dry-run'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.ends_at', $endsAt->toDateTimeString());

        $this->assertSame(
            $endsAt->toDateTimeString(),
            (string) DB::table('mp_vendor_subscriptions')->where('id', $subscriptionId)->value('ends_at')
        );
    }

    public function test_a_cancelled_subscription_cannot_be_cancelled_again(): void
    {
        $planId = $this->makePlan();
        $subscriptionId = $this->makeSubscription($planId, 'cancelled', ['cancelled_at' => now()]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions/'.$subscriptionId.'/cancel',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'cancel-twice'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'subscription_already_cancelled');
    }

    public function test_assigning_a_plan_previews_without_creating_a_subscription(): void
    {
        $planId = $this->makePlan();
        $vendor = $this->makeCustomer();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/vendor-subscriptions',
            ['customer_id' => $vendor->id, 'subscription_plan_id' => $planId],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'assign-dry-run'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.plan_name', 'Free Monthly')
            ->assertJsonPath('data.amount', 0);

        $this->assertSame(0, DB::table('mp_vendor_subscriptions')->count());
    }

    public function test_a_read_only_token_cannot_write_plans(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/subscription-plans',
            ['name' => 'Starter', 'price' => 0, 'duration_value' => 1, 'duration_unit' => 'month', 'status' => 'published'],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'read-only-plan-write'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    protected function makePlan(array $overrides = []): int
    {
        return DB::table('mp_subscription_plans')->insertGetId(array_merge([
            'name' => 'Free Monthly',
            'description' => null,
            'price' => 0,
            'duration_value' => 1,
            'duration_unit' => 'month',
            'options' => json_encode(['product_limit' => -1]),
            'is_default' => 1,
            'order' => 0,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeSubscription(int $planId, string $status, array $overrides = []): int
    {
        return DB::table('mp_vendor_subscriptions')->insertGetId(array_merge([
            'customer_id' => $this->makeCustomer()->id,
            'subscription_plan_id' => $planId,
            'plan_data' => json_encode([
                'name' => 'Free Monthly',
                'price' => 0,
                'duration_value' => 1,
                'duration_unit' => 'month',
                'options' => ['product_limit' => -1],
            ]),
            'amount' => 0,
            'sub_total' => 0,
            'tax_amount' => 0,
            'tax_rate' => 0,
            'currency' => 'BDT',
            'status' => $status,
            'starts_at' => $status === 'active' ? now()->subDay() : null,
            'ends_at' => null,
            'auto_renew' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
