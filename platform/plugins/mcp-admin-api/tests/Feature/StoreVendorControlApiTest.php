<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class StoreVendorControlApiTest extends TestCase
{
    protected function adminHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function makeStore(array $overrides = []): int
    {
        return (int) DB::table('mp_stores')->insertGetId(array_merge([
            'name' => 'Store '.uniqid(),
            'email' => 'store'.uniqid().'@example.com',
            'phone' => '01700000002',
            'status' => 'published',
            'is_verified' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeVendor(array $overrides = []): int
    {
        return (int) DB::table('ec_customers')->insertGetId(array_merge([
            'name' => 'Vendor '.uniqid(),
            'email' => 'vendor'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'phone' => '01700000003',
            'status' => 'activated',
            'is_vendor' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeStoreProduct(int $storeId, array $overrides = []): int
    {
        return (int) DB::table('ec_products')->insertGetId(array_merge([
            'name' => 'Store product '.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'price' => 100,
            'quantity' => 5,
            'status' => 'published',
            'store_id' => $storeId,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeStoreOrder(int $storeId): int
    {
        return (int) DB::table('ec_orders')->insertGetId([
            'code' => 'ORD-'.uniqid(),
            'status' => 'completed',
            'is_finished' => 1,
            'amount' => 100,
            'sub_total' => 100,
            'store_id' => $storeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_the_store_delete_needs_its_permission_idempotency_key_and_a_confirmed_dry_run(): void
    {
        $store = $this->makeStore();
        $this->makeStoreProduct($store);

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $readToken = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->deleteJson('/api/v1/admin-mcp/stores/'.$store, [], $this->authHeaders($readToken))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'marketplace.store.destroy');

        $this->app['auth']->forgetGuards();
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/stores/'.$store, [], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->deleteJson('/api/v1/admin-mcp/stores/'.$store, [], $this->keyed($headers, 'store-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.name', DB::table('mp_stores')->where('id', $store)->value('name'))
            ->assertJsonPath('after.products_deleted', 1)
            ->assertJsonPath('after.orders_detached', 0);

        $this->assertSame(1, DB::table('mp_stores')->count());
        $this->assertSame(1, DB::table('ec_products')->count());
    }

    public function test_a_live_store_delete_removes_the_store_its_products_and_detaches_the_orders(): void
    {
        $store = $this->makeStore();
        $this->makeStoreProduct($store);
        $this->makeStoreProduct($store, ['status' => 'draft']);
        $order = $this->makeStoreOrder($store);
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/stores/'.$store, ['dry_run' => false], $this->keyed($headers, 'store-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required')
            ->assertJsonPath('products_deleted', 2)
            ->assertJsonPath('orders_detached', 1);

        $this->deleteJson('/api/v1/admin-mcp/stores/'.$store, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'store-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true)
            ->assertJsonPath('data.products_deleted', 2)
            ->assertJsonPath('data.orders_detached', 1);

        $this->assertSame(0, DB::table('mp_stores')->count());
        $this->assertSame(0, DB::table('ec_products')->count());
        $this->assertNull(DB::table('ec_orders')->where('id', $order)->value('store_id'));
    }

    public function test_the_store_delete_reports_a_missing_store(): void
    {
        $this->deleteJson('/api/v1/admin-mcp/stores/99999', [], $this->keyed($this->adminHeaders(), 'store-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'store_not_found');
    }

    public function test_blocking_a_vendor_needs_the_control_permission_and_a_reason(): void
    {
        $vendor = $this->makeVendor();
        $store = $this->makeStore(['customer_id' => $vendor]);
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/block', [], $this->keyed($headers, 'block-no-reason'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/block', ['reason' => 'Fraud'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame('activated', DB::table('ec_customers')->where('id', $vendor)->value('status'));
        $this->assertSame('published', DB::table('mp_stores')->where('id', $store)->value('status'));

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/block', ['reason' => 'Fraud'], $this->keyed($this->authHeaders($token), 'block-perm'))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'marketplace.vendors.control');
    }

    public function test_blocking_a_vendor_locks_the_customer_blocks_the_store_and_its_published_products(): void
    {
        $vendor = $this->makeVendor();
        $store = $this->makeStore(['customer_id' => $vendor]);
        $published = $this->makeStoreProduct($store);
        $draft = $this->makeStoreProduct($store, ['status' => 'draft']);
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/block', [
            'reason' => 'Repeated counterfeit reports',
            'dry_run' => true,
        ], $this->keyed($headers, 'block-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.customer_status', 'locked')
            ->assertJsonPath('after.store_status', 'blocked')
            ->assertJsonPath('after.affected_products', 1);

        $this->assertSame('activated', DB::table('ec_customers')->where('id', $vendor)->value('status'));
        $this->assertSame('published', DB::table('mp_stores')->where('id', $store)->value('status'));

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/block', [
            'reason' => 'Repeated counterfeit reports',
            'dry_run' => false,
        ], $this->keyed($headers, 'block-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.customer_status', 'locked')
            ->assertJsonPath('data.store_status', 'blocked')
            ->assertJsonPath('data.block_reason', 'Repeated counterfeit reports');

        $this->assertSame('locked', DB::table('ec_customers')->where('id', $vendor)->value('status'));
        $this->assertSame('Repeated counterfeit reports', DB::table('ec_customers')->where('id', $vendor)->value('block_reason'));
        $this->assertSame('blocked', DB::table('mp_stores')->where('id', $store)->value('status'));

        // The Store updating hook pushes the status onto the published products only.
        $this->assertSame('blocked', DB::table('ec_products')->where('id', $published)->value('status'));
        $this->assertSame('draft', DB::table('ec_products')->where('id', $draft)->value('status'));
    }

    public function test_a_vendor_that_is_not_activated_cannot_be_blocked(): void
    {
        $vendor = $this->makeVendor(['status' => 'locked']);
        $this->makeStore(['customer_id' => $vendor, 'status' => 'blocked']);

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/block', [
            'reason' => 'Again',
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'block-twice'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'vendor_not_blockable');
    }

    public function test_unblocking_restores_the_customer_republishes_the_store_and_its_products(): void
    {
        $vendor = $this->makeVendor(['status' => 'locked', 'block_reason' => 'Chargebacks']);
        $store = $this->makeStore(['customer_id' => $vendor, 'status' => 'blocked']);
        $product = $this->makeStoreProduct($store, ['status' => 'blocked']);
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/unblock', [], $this->keyed($headers, 'unblock-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.customer_status', 'activated');

        $this->assertSame('locked', DB::table('ec_customers')->where('id', $vendor)->value('status'));

        $this->postJson('/api/v1/admin-mcp/vendors/'.$vendor.'/unblock', ['dry_run' => false], $this->keyed($headers, 'unblock-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.customer_status', 'activated')
            ->assertJsonPath('data.store_status', 'published')
            ->assertJsonPath('data.block_reason', null);

        $this->assertSame('activated', DB::table('ec_customers')->where('id', $vendor)->value('status'));
        $this->assertNull(DB::table('ec_customers')->where('id', $vendor)->value('block_reason'));
        $this->assertSame('published', DB::table('mp_stores')->where('id', $store)->value('status'));
        $this->assertSame('published', DB::table('ec_products')->where('id', $product)->value('status'));
    }

    public function test_a_locked_customer_who_is_not_a_vendor_cannot_be_unblocked(): void
    {
        $customer = $this->makeCustomer();

        $this->postJson('/api/v1/admin-mcp/vendors/'.$customer->id.'/unblock', ['dry_run' => false], $this->keyed($this->adminHeaders(), 'unblock-nonvendor'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'vendor_not_blocked');
    }
}
