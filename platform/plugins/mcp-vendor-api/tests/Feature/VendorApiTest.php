<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

// Both plugins intentionally ship without a composer.json, so their test
// namespaces are not in Composer's autoload map. Load the support classes
// explicitly (the vendor schema reuses the admin ecommerce schema).
require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

class VendorApiTest extends TestCase
{
    public function test_customer_token_gets_403(): void
    {
        $token = $this->tokenFor($this->makeCustomer(), ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_token_required')
            ->assertJsonPath('reason', 'not_a_vendor');
    }

    public function test_vendor_without_store_gets_403(): void
    {
        $customerId = DB::table('ec_customers')->insertGetId([
            'name' => 'Storeless vendor',
            'email' => 'storeless'.uniqid().'@example.com',
            'status' => 'activated',
            'is_vendor' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vendor = Vendor::query()->findOrFail($customerId);
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_store_unavailable')
            ->assertJsonPath('reason', 'no_store');
    }

    public function test_blocked_store_gets_403(): void
    {
        [$vendor] = $this->makeVendor(['status' => 'blocked']);
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/store', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_store_unavailable')
            ->assertJsonPath('reason', 'store_blocked');
    }

    public function test_health_reports_the_authenticated_vendor_store_and_abilities(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.store.id', $store->id)
            ->assertJsonPath('data.vendor.id', $vendor->id)
            ->assertJsonPath('data.capabilities.read', true)
            ->assertJsonPath('data.capabilities.write', false)
            ->assertJsonPath('data.token.never_expires', true);
    }

    public function test_wildcard_token_is_rejected_everywhere(): void
    {
        [$vendor] = $this->makeVendor();
        // Sanctum's createToken() default; botble/api mints these by passing no abilities.
        $token = $this->tokenFor($vendor, ['*']);

        foreach (['health', 'store'] as $path) {
            $this->getJson('/api/v1/vendor-mcp/'.$path, $this->authHeaders($token))
                ->assertStatus(403)
                ->assertJsonPath('code', 'wildcard_token_not_allowed');
        }

        $this->patchJson('/api/v1/vendor-mcp/store', ['name' => 'Wildcard'], $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'wildcard_token_not_allowed');
    }

    public function test_read_only_token_cannot_write_the_store(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->patchJson('/api/v1/vendor-mcp/store', ['name' => 'New name'], $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability')
            ->assertJsonPath('required_abilities.0', 'vendor:write');
    }

    public function test_scoped_products_token_can_read_products_but_not_orders(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->makeProduct($store);
        $token = $this->tokenFor($vendor, ['vendor:products']);

        $this->getJson('/api/v1/vendor-mcp/products', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.0.store_id', $store->id);

        $this->getJson('/api/v1/vendor-mcp/orders', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    public function test_vendor_cannot_read_or_mutate_another_stores_products(): void
    {
        [$vendorA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();
        $productB = $this->makeProduct($storeB, ['quantity' => 9]);

        $token = $this->tokenFor($vendorA, ['vendor:read', 'vendor:write']);

        $this->getJson('/api/v1/vendor-mcp/products/'.$productB->id, $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'product_not_found');

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$productB->id.'/inventory',
            ['quantity' => 1],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'product_not_found');

        $this->deleteJson(
            '/api/v1/vendor-mcp/products/'.$productB->id,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(404);

        $this->assertSame(9, (int) DB::table('ec_products')->where('id', $productB->id)->value('quantity'));
        $this->assertSame(1, DB::table('ec_products')->where('id', $productB->id)->count());
    }

    public function test_product_create_ignores_a_supplied_store_id(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $response = $this->postJson('/api/v1/vendor-mcp/products', [
            'name' => 'New vendor product',
            'price' => 25,
            'quantity' => 3,
            'store_id' => $storeB->id,
        ], $this->authHeaders($token))
            ->assertStatus(201)
            ->assertJsonPath('data.store_id', $store->id);

        $this->assertSame(
            $store->id,
            (int) DB::table('ec_products')->where('id', $response->json('data.id'))->value('store_id')
        );
    }

    public function test_product_create_keeps_the_requested_status_and_defaults_to_published(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $draft = $this->postJson('/api/v1/vendor-mcp/products', [
            'name' => 'Draft product',
            'price' => 10,
            'status' => 'draft',
        ], $this->authHeaders($token))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'draft');

        $this->assertSame(
            'draft',
            DB::table('ec_products')->where('id', $draft->json('data.id'))->value('status')
        );

        $default = $this->postJson('/api/v1/vendor-mcp/products', [
            'name' => 'Default status product',
            'price' => 10,
        ], $this->authHeaders($token))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'published');

        $this->assertSame(
            'published',
            DB::table('ec_products')->where('id', $default->json('data.id'))->value('status')
        );
    }

    public function test_product_update_can_change_the_status(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $product = $this->makeProduct($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/products/'.$product->id, ['status' => 'draft'], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'draft');

        $this->assertSame(
            'draft',
            DB::table('ec_products')->where('id', $product->id)->value('status')
        );
    }

    public function test_store_update_rejects_protected_fields_and_saves_vacation_mode(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/store', ['status' => 'published'], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');

        $this->patchJson(
            '/api/v1/vendor-mcp/store',
            ['vacation_mode' => true, 'vacation_message' => 'Back next week'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.vacation_mode', true)
            ->assertJsonPath('data.vacation_message', 'Back next week');

        $this->assertSame(1, (int) DB::table('mp_stores')->where('id', $store->id)->value('vacation_mode'));
    }

    public function test_vendor_cannot_read_another_stores_orders_or_ship_them(): void
    {
        [$vendorA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();
        $orderB = $this->makeOrder($storeB);

        $token = $this->tokenFor($vendorA, ['vendor:read', 'vendor:write']);

        $this->getJson('/api/v1/vendor-mcp/orders/'.$orderB, $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$orderB.'/shipment',
            ['tracking_id' => 'TRACK-X'],
            $this->authHeaders($token)
        )
            ->assertStatus(404);

        $this->assertSame(0, DB::table('ec_shipments')->where('order_id', $orderB)->count());
    }

    public function test_vendor_can_update_their_own_shipment(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/shipment',
            ['status' => 'picking', 'tracking_id' => 'TRACK-1', 'shipping_company_name' => 'Pathao'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.tracking_id', 'TRACK-1')
            ->assertJsonPath('data.status', 'picking');

        $this->assertSame(1, DB::table('ec_shipments')->where('order_id', $order)->count());
        $this->assertSame(1, DB::table('ec_shipment_histories')->where('order_id', $order)->count());
    }

    public function test_withdrawals_are_scoped_and_respect_the_vendor_balance(): void
    {
        [$vendorA] = $this->makeVendor([], 100);
        [$vendorB] = $this->makeVendor([], 500);

        $token = $this->tokenFor($vendorA, ['vendor:read', 'vendor:write']);

        $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 40], $this->authHeaders($token))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount', 40);

        $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 100000], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'insufficient_balance');

        $this->getJson('/api/v1/vendor-mcp/withdrawals', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->assertSame(60.0, (float) DB::table('mp_vendor_info')->where('customer_id', $vendorA->id)->value('balance'));
        $this->assertSame(0, DB::table('mp_customer_withdrawals')->where('customer_id', $vendorB->id)->count());
    }

    public function test_a_withdrawal_rechecks_the_balance_inside_the_transaction(): void
    {
        [$vendor] = $this->makeVendor([], 50);

        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:write']);

        $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 50], $this->authHeaders($token))
            ->assertStatus(201);

        // The wallet is re-read under lock inside the transaction, so the empty
        // balance left by the first request is the one the second is checked against.
        $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 50], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'insufficient_balance')
            ->assertJsonPath('available_balance', 0);

        $this->assertSame(0.0, (float) DB::table('mp_vendor_info')->where('customer_id', $vendor->id)->value('balance'));
    }

    public function test_summary_only_counts_the_authenticated_store(): void
    {
        [$vendorA, $storeA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();

        $this->makeOrder($storeA, ['amount' => 150]);
        $this->makeOrder($storeB, ['amount' => 900]);

        $token = $this->tokenFor($vendorA, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/summary', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.orders_count', 1)
            ->assertJsonPath('data.orders_total', 150)
            ->assertJsonPath('data.store.id', $storeA->id);
    }

    public function test_pricing_rejects_configurable_products(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $parent = $this->makeProduct($store, ['price' => 200]);
        $child = $this->makeProduct($store, ['price' => 200, 'is_variation' => true]);

        DB::table('ec_product_variations')->insert([
            'product_id' => $child->id,
            'configurable_product_id' => $parent->id,
            'is_default' => true,
        ]);

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$parent->id.'/pricing',
            ['price' => 180],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'configurable_product_pricing_unsupported');
    }

    public function test_variations_cannot_be_created_on_another_stores_product(): void
    {
        [$vendorA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();
        $parentB = $this->makeProduct($storeB);

        $token = $this->tokenFor($vendorA, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/products/'.$parentB->id.'/variations',
            ['attribute_ids' => [1], 'price' => 10],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'product_not_found');
    }
}
