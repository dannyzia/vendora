<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

// The plugin intentionally has no composer.json, so its test namespace is not
// in Composer's autoload map. Load the test support classes explicitly.
require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class AdminApiTest extends TestCase
{
    public function test_customer_sanctum_token_gets_403_on_health(): void
    {
        $customer = $this->makeCustomer();
        $token = $this->tokenFor($customer, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/health', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'admin_token_required');
    }

    public function test_expired_admin_token_gets_401(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read'], now()->subMinute());

        $this->getJson('/api/v1/admin-mcp/health', $this->authHeaders($token))
            ->assertStatus(401);
    }

    public function test_read_only_token_gets_403_on_inventory_write(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $product = $this->makeProduct();
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 10, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'read-only-key'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    public function test_staff_missing_inventory_permission_gets_403(): void
    {
        $staff = $this->makeAdmin(false, ['products.index' => true]);
        $product = $this->makeProduct();
        $token = $this->tokenFor($staff, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 10, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'no-permission-key'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_dry_run_defaults_to_true_and_makes_no_database_changes(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $product = $this->makeProduct(['quantity' => 5]);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 999],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'dry-run-key'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.quantity', 5)
            ->assertJsonPath('after.quantity', 999);

        $this->assertSame(5, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
    }

    public function test_dry_run_is_not_cached_so_the_same_key_can_be_reused_for_the_live_write(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $product = $this->makeProduct(['quantity' => 5]);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $headers = array_merge($this->authHeaders($token), ['Idempotency-Key' => 'dry-then-live-key']);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 9],
            $headers
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 9, 'dry_run' => false],
            $headers
        )
            ->assertStatus(200)
            ->assertHeaderMissing('Idempotency-Replayed')
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.quantity', 9);

        $this->assertSame(9, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
    }

    public function test_live_inventory_update_is_audited_and_idempotent(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $product = $this->makeProduct(['quantity' => 5]);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $headers = array_merge($this->authHeaders($token), ['Idempotency-Key' => 'live-key']);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 42, 'dry_run' => false],
            $headers
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.quantity', 42);

        $this->assertSame(42, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
        $this->assertSame(1, DB::table('mcp_admin_audit_logs')->count());

        // Same idempotency key replays the cached response and must not re-run the write.
        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/inventory',
            ['quantity' => 7, 'dry_run' => false],
            $headers
        )
            ->assertStatus(200)
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertJsonPath('data.quantity', 42);

        $this->assertSame(42, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
        $this->assertSame(1, DB::table('mcp_admin_audit_logs')->count());
    }

    public function test_pricing_blocks_large_drops_and_configurable_products(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $product = $this->makeProduct(['price' => 100, 'sale_price' => null, 'sale_type' => 0]);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/pricing',
            ['price' => 40, 'sale_type' => 0, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'price-drop-key'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'price_drop_confirmation_required');

        $this->assertEquals(100, DB::table('ec_products')->where('id', $product->id)->value('price'));

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/pricing',
            ['price' => 40, 'sale_type' => 0, 'dry_run' => false, 'confirm_large_change' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'price-drop-confirmed-key'])
        )
            ->assertStatus(200)
            ->assertJsonPath('data.price', 40);

        $parent = $this->makeProduct(['price' => 200]);
        $variationProduct = $this->makeProduct(['price' => 200, 'is_variation' => true]);

        DB::table('ec_product_variations')->insert([
            'product_id' => $variationProduct->id,
            'configurable_product_id' => $parent->id,
            'is_default' => true,
        ]);

        $this->patchJson(
            '/api/v1/admin-mcp/products/'.$parent->id.'/pricing',
            ['price' => 180, 'sale_type' => 0, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'configurable-key'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'configurable_product_pricing_unsupported');
    }

    public function test_read_endpoints_do_not_leak_sensitive_fields(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $product = $this->makeProduct(['cost_per_item' => 99.99]);

        $products = $this->getJson('/api/v1/admin-mcp/products', $this->authHeaders($token))
            ->assertStatus(200);

        $this->assertStringNotContainsString('cost_per_item', $products->getContent());
        $this->assertStringNotContainsString('99.99', $products->getContent());

        // Currency is read defensively: present as a key even when the store has no currency row.
        $this->assertArrayHasKey('currency', $products->json('data.0'));

        $customerId = DB::table('ec_customers')->insertGetId([
            'name' => 'Withdrawal Vendor',
            'email' => 'vendor'.uniqid().'@example.com',
            'status' => 'activated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('mp_customer_withdrawals')->insert([
            'customer_id' => $customerId,
            'fee' => 1,
            'amount' => 50,
            'current_balance' => 10,
            'currency' => 'BDT',
            'description' => 'Payout',
            'payment_channel' => 'bank_transfer',
            'status' => 'pending',
            'bank_info' => json_encode(['account_number' => 'SECRET-IBAN-123']),
            'images' => json_encode(['private-proof.jpg']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $withdrawals = $this->getJson('/api/v1/admin-mcp/withdrawals', $this->authHeaders($token))
            ->assertStatus(200);

        $content = $withdrawals->getContent();

        $this->assertStringNotContainsString('bank_info', $content);
        $this->assertStringNotContainsString('SECRET-IBAN-123', $content);
        $this->assertStringNotContainsString('private-proof.jpg', $content);
        $this->assertStringNotContainsString('images', $content);

        // Keep the created product referenced so static analysis does not flag it.
        $this->assertNotNull($product->id);
    }
}
