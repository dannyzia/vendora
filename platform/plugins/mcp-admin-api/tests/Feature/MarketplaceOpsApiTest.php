<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Support\Facades\DB;

// The plugin intentionally has no composer.json, so its test namespace is not
// in Composer's autoload map. Load the test support classes explicitly.
require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Plan B2: the rest of the marketplace screen set through the admin API —
 * marketplace settings and the mode switch, store verification, the unverified
 * vendor queue, the revenue ledger and the message inbox.
 *
 * The revenue write moves a vendor balance; only its guards and one live movement
 * are covered here. It still needs the P0 Auditor pass before it can be called
 * done, because no test drives it against real order data.
 */
class MarketplaceOpsApiTest extends TestCase
{
    public function test_reading_settings_requires_the_marketplace_settings_permission(): void
    {
        $staff = $this->makeAdmin(false, ['products.index' => true]);
        $token = $this->tokenFor($staff, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/marketplace/settings', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_reading_settings_returns_the_money_model(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/settings', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.mode', 'commission')
            ->assertJsonPath('data.has_vendor_subscriptions', false);

        $this->assertContains('subscription', $response->json('data.mode_options'));
        $this->assertContains('hybrid', $response->json('data.mode_options'));
        $this->assertNull($response->json('data.default_plan'));
    }

    public function test_settings_update_requires_an_idempotency_key(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/marketplace/settings',
            ['verify_vendor' => false],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');
    }

    public function test_a_live_settings_write_needs_the_system_confirmation(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/marketplace/settings',
            ['mode' => 'subscription', 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'settings-no-confirm'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->assertSame('commission', $this->storedSetting($this->modeKey(), 'commission'));
    }

    public function test_settings_dry_run_previews_the_change_and_writes_nothing(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/marketplace/settings',
            ['mode' => 'subscription', 'verify_vendor' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'settings-dry-run'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.mode', 'commission')
            ->assertJsonPath('after.mode', 'subscription')
            ->assertJsonPath('after.verify_vendor', false);

        $this->assertSame('commission', $this->storedSetting($this->modeKey(), 'commission'));
    }

    public function test_switching_mode_live_warns_when_the_new_mode_needs_a_default_plan(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $response = $this->patchJson(
            '/api/v1/admin-mcp/marketplace/settings',
            ['mode' => 'subscription', 'dry_run' => false, 'confirm_system_change' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'settings-live-mode'])
        )->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.mode', 'subscription')
            ->assertJsonPath('data.has_vendor_subscriptions', true);

        $this->assertSame(['no_default_plan'], $response->json('warnings'));
        $this->assertSame('subscription', $this->storedSetting($this->modeKey(), 'commission'));
    }

    public function test_switching_back_to_commission_has_no_warning(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $this->modeKey()],
            ['value' => 'subscription', 'created_at' => now(), 'updated_at' => now()]
        );

        app(SettingStore::class)->load(true);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/marketplace/settings',
            ['mode' => 'commission', 'dry_run' => false, 'confirm_system_change' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'settings-back-to-commission'])
        )
            ->assertStatus(200)
            ->assertJsonPath('data.mode', 'commission')
            ->assertJsonPath('warnings', []);
    }

    public function test_verifying_a_store_dry_run_writes_nothing(): void
    {
        $storeId = $this->makeStore();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/verify',
            ['verification_note' => 'Documents checked'],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'verify-dry-run'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.is_verified', false)
            ->assertJsonPath('after.is_verified', true)
            ->assertJsonPath('after.verification_note', 'Documents checked');

        $row = DB::table('mp_stores')->where('id', $storeId)->first();
        $this->assertSame(0, (int) $row->is_verified);
        $this->assertNull($row->verified_at);
    }

    public function test_verifying_a_store_live_sets_the_verification_columns(): void
    {
        $storeId = $this->makeStore();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/verify',
            ['verification_note' => 'Documents checked', 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'verify-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.is_verified', true)
            ->assertJsonPath('vendor_notified', false);

        $row = DB::table('mp_stores')->where('id', $storeId)->first();
        $this->assertSame(1, (int) $row->is_verified);
        $this->assertNotNull($row->verified_at);
        $this->assertSame($admin->id, (int) $row->verified_by);
        $this->assertSame('Documents checked', $row->verification_note);
    }

    public function test_verifying_an_already_verified_store_is_refused(): void
    {
        $storeId = $this->makeStore(['is_verified' => 1]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/verify',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'verify-twice'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'store_already_verified');
    }

    public function test_unverifying_a_store_clears_the_verification_columns(): void
    {
        $storeId = $this->makeStore(['is_verified' => 1, 'verified_at' => now(), 'verification_note' => 'old']);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/unverify',
            ['verification_note' => 'Documents expired', 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'unverify-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('data.is_verified', false);

        $row = DB::table('mp_stores')->where('id', $storeId)->first();
        $this->assertSame(0, (int) $row->is_verified);
        $this->assertNull($row->verified_at);
        $this->assertNull($row->verified_by);
    }

    public function test_the_unverified_vendor_queue_lists_only_unverified_vendors(): void
    {
        $pending = $this->makeVendor(['name' => 'Pending Vendor']);
        $this->makeStore(['customer_id' => $pending->id, 'name' => 'Pending Store']);

        $verified = $this->makeVendor(['name' => 'Verified Vendor', 'vendor_verified_at' => now()]);
        $this->makeStore(['customer_id' => $verified->id, 'name' => 'Verified Store']);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/unverified-vendors', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Pending Vendor')
            ->assertJsonPath('data.0.store.name', 'Pending Store');

        $this->assertSame(1, $response->json('meta.total'));
    }

    public function test_approving_a_vendor_dry_run_leaves_it_unverified(): void
    {
        $vendor = $this->makeVendor();
        $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/unverified-vendors/'.$vendor->id.'/approve',
            [],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'approve-vendor-dry'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.vendor_verified_at', null);

        $this->assertNull(DB::table('ec_customers')->where('id', $vendor->id)->value('vendor_verified_at'));
    }

    public function test_approving_a_vendor_live_marks_it_verified(): void
    {
        $vendor = $this->makeVendor();
        $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $response = $this->postJson(
            '/api/v1/admin-mcp/marketplace/unverified-vendors/'.$vendor->id.'/approve',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'approve-vendor-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false);

        $this->assertNotNull($response->json('data.vendor_verified_at'));
        $this->assertNotNull(DB::table('ec_customers')->where('id', $vendor->id)->value('vendor_verified_at'));
    }

    public function test_approving_an_already_verified_vendor_is_refused(): void
    {
        $vendor = $this->makeVendor(['vendor_verified_at' => now()]);
        $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/unverified-vendors/'.$vendor->id.'/approve',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'approve-vendor-twice'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'vendor_not_found_or_verified');
    }

    public function test_rejecting_a_vendor_needs_the_delete_confirmation(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/unverified-vendors/'.$vendor->id.'/reject',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'reject-no-confirm'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertNotNull(DB::table('mp_stores')->where('id', $storeId)->first());
    }

    public function test_rejecting_a_vendor_dry_run_lists_what_would_be_deleted(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore([
            'customer_id' => $vendor->id,
            'certificate_file' => 'certificates/acme.pdf',
        ]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/unverified-vendors/'.$vendor->id.'/reject',
            [],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'reject-dry'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('would_delete.store_id', $storeId)
            ->assertJsonPath('would_delete.certificate_file', 'certificates/acme.pdf');

        $this->assertNotNull(DB::table('mp_stores')->where('id', $storeId)->first());
        $this->assertSame(1, (int) DB::table('ec_customers')->where('id', $vendor->id)->value('is_vendor'));
    }

    public function test_rejecting_a_vendor_live_removes_the_store_and_the_vendor_flag(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/unverified-vendors/'.$vendor->id.'/reject',
            ['dry_run' => false, 'confirm_delete' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'reject-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('data.rejected', true)
            ->assertJsonPath('data.store_deleted', true);

        $this->assertNull(DB::table('mp_stores')->where('id', $storeId)->first());
        $this->assertSame(0, (int) DB::table('ec_customers')->where('id', $vendor->id)->value('is_vendor'));
    }

    public function test_store_revenues_return_the_ledger_and_the_balance(): void
    {
        $vendor = $this->makeVendor(['balance' => 250, 'total_revenue' => 400]);
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);
        $this->makeRevenue($vendor->id, ['amount' => 100, 'type' => 'add-amount']);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/revenues', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.0.amount', 100)
            ->assertJsonPath('data.0.type', 'add-amount')
            ->assertJsonPath('balance.balance', 250)
            ->assertJsonPath('balance.total_revenue', 400)
            ->assertJsonPath('store.id', $storeId);

        $this->assertSame(1, $response->json('meta.total'));
        $this->assertContains('subtract-amount', $response->json('types'));
    }

    public function test_the_global_revenue_ledger_filters_by_store(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);
        $otherVendor = $this->makeVendor();
        $this->makeRevenue($vendor->id, ['amount' => 40]);
        $this->makeRevenue($otherVendor->id, ['amount' => 90]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson(
            '/api/v1/admin-mcp/marketplace/revenues?store_id='.$storeId,
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.0.amount', 40);

        $this->assertSame(1, $response->json('meta.total'));
    }

    public function test_a_store_without_customer_reports_a_missing_ledger_rather_than_a_server_error(): void
    {
        $storeId = $this->makeStore(['customer_id' => null]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->getJson('/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/revenues', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'store_customer_missing');
    }

    public function test_a_revenue_write_needs_an_idempotency_key(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/revenues',
            ['type' => 'add-amount', 'amount' => 50],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, DB::table('mp_customer_revenues')->count());
    }

    public function test_a_revenue_dry_run_writes_nothing(): void
    {
        $vendor = $this->makeVendor(['balance' => 10, 'total_revenue' => 10]);
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/revenues',
            ['type' => 'add-amount', 'amount' => 50, 'description' => 'Goodwill credit'],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'revenue-dry'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.balance', 10)
            ->assertJsonPath('after.balance', 60)
            ->assertJsonPath('would_create.amount', 50)
            ->assertJsonPath('would_create.type', 'add-amount');

        $this->assertSame(0, DB::table('mp_customer_revenues')->count());
        $this->assertSame(10.0, (float) DB::table('ec_customers')->where('id', $vendor->id)->value('balance'));
    }

    public function test_a_live_revenue_write_needs_the_financial_confirmation(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/revenues',
            ['type' => 'add-amount', 'amount' => 50, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'revenue-no-confirm'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->assertSame(0, DB::table('mp_customer_revenues')->count());
    }

    public function test_a_live_revenue_write_moves_the_balance_and_records_the_row(): void
    {
        $vendor = $this->makeVendor(['balance' => 10, 'total_revenue' => 10]);
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $response = $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/revenues',
            ['type' => 'subtract-amount', 'amount' => 25, 'description' => 'Chargeback', 'dry_run' => false, 'confirm_financial_action' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'revenue-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false);

        $this->assertSame(-15.0, (float) $response->json('after.balance'));

        // The panel stores the amount as entered and lets the type carry the sign.
        $row = DB::table('mp_customer_revenues')->first();
        $this->assertSame(25.0, (float) $row->amount);
        $this->assertSame('subtract-amount', $row->type);
        $this->assertSame('Chargeback', $row->description);

        $customer = DB::table('ec_customers')->where('id', $vendor->id)->first();
        $this->assertSame(-15.0, (float) $customer->balance);
        $this->assertSame(-15.0, (float) $customer->total_revenue);
    }

    public function test_the_inbox_is_hidden_when_the_messaging_system_is_switched_off(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => MarketplaceHelper::getSettingKey('enabled_messaging_system')],
            ['value' => '0', 'created_at' => now(), 'updated_at' => now()]
        );

        app(SettingStore::class)->load(true);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->getJson('/api/v1/admin-mcp/marketplace/messages', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'messaging_disabled');
    }

    public function test_the_inbox_lists_messages_and_shows_one_in_full(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id, 'name' => 'Acme Store']);
        $messageId = $this->makeMessage($storeId, ['name' => 'Buyer', 'content' => 'Is this in stock?']);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/marketplace/messages', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Buyer')
            ->assertJsonPath('data.0.store_name', 'Acme Store')
            ->assertJsonMissingPath('data.0.content');

        $this->getJson('/api/v1/admin-mcp/marketplace/messages/'.$messageId, $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.content', 'Is this in stock?');
    }

    public function test_deleting_a_message_needs_the_delete_confirmation(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);
        $messageId = $this->makeMessage($storeId);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->deleteJson(
            '/api/v1/admin-mcp/marketplace/messages/'.$messageId,
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'message-no-confirm'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertNotNull(DB::table('mp_messages')->where('id', $messageId)->first());
    }

    public function test_deleting_a_message_live_removes_it(): void
    {
        $vendor = $this->makeVendor();
        $storeId = $this->makeStore(['customer_id' => $vendor->id]);
        $messageId = $this->makeMessage($storeId);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->deleteJson(
            '/api/v1/admin-mcp/marketplace/messages/'.$messageId,
            ['dry_run' => false, 'confirm_delete' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'message-delete-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertNull(DB::table('mp_messages')->where('id', $messageId)->first());
    }

    public function test_a_read_only_token_cannot_verify_a_store(): void
    {
        $storeId = $this->makeStore();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->postJson(
            '/api/v1/admin-mcp/marketplace/stores/'.$storeId.'/verify',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'read-only-verify'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    /**
     * The stored key the marketplace helper actually reads. The plugin prefix comes
     * from config, which is not loaded in the suite, so it is resolved through the
     * same helper instead of hard-coding `marketplace_`.
     */
    protected function modeKey(): string
    {
        return MarketplaceHelper::getSettingKey('mode');
    }

    protected function storedSetting(string $key, string $default = ''): string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? $default : (string) $value;
    }

    protected function makeVendor(array $overrides = []): object
    {
        return DB::table('ec_customers')->find(DB::table('ec_customers')->insertGetId(array_merge([
            'name' => 'Vendor '.uniqid(),
            'email' => 'vendor'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'phone' => '01700000001',
            'status' => 'activated',
            'is_vendor' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides)));
    }

    protected function makeStore(array $overrides = []): int
    {
        return DB::table('mp_stores')->insertGetId(array_merge([
            'name' => 'Store '.uniqid(),
            'email' => 'store'.uniqid().'@example.com',
            'phone' => '01700000002',
            'status' => 'published',
            'customer_id' => null,
            'is_verified' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeRevenue(int $customerId, array $overrides = []): int
    {
        return DB::table('mp_customer_revenues')->insertGetId(array_merge([
            'customer_id' => $customerId,
            'order_id' => 0,
            'sub_amount' => 100,
            'fee' => 0,
            'amount' => 100,
            'current_balance' => 100,
            'currency' => 'BDT',
            'description' => 'Order revenue',
            'user_id' => 0,
            'type' => 'add-amount',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeMessage(int $storeId, array $overrides = []): int
    {
        return DB::table('mp_messages')->insertGetId(array_merge([
            'store_id' => $storeId,
            'customer_id' => null,
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'content' => 'Hello',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
