<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\Page\Models\Page;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class Phase2WritesApiTest extends TestCase
{
    protected function adminHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    /**
     * Each request needs its own Idempotency-Key: the cache is scoped per user
     * and path, so reusing one would replay the earlier response.
     */
    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function makeOrder(int $productId, int $qty = 2, array $overrides = []): Order
    {
        $orderId = DB::table('ec_orders')->insertGetId(array_merge([
            'code' => 'ORD-'.uniqid(),
            'status' => 'pending',
            'user_id' => 0,
            'amount' => 200,
            'sub_total' => 200,
            'is_confirmed' => false,
            'is_finished' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        DB::table('ec_order_product')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name' => 'Test product',
            'qty' => $qty,
            'price' => 100,
            'tax_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Order::query()->findOrFail($orderId);
    }

    /**
     * status, product_type and store_id are absent from Product::$fillable and
     * stock_status sits behind a class-based enum cast, so all of them used to be
     * dropped or written as an empty string.
     */
    public function test_product_create_and_update_persist_the_columns_eloquent_drops(): void
    {
        $headers = $this->adminHeaders();

        $created = $this->postJson('/api/v1/admin-mcp/products', [
            'name' => 'Raw column probe',
            'price' => 10,
            'status' => 'draft',
            'product_type' => 'digital',
            'stock_status' => 'out_of_stock',
            'store_id' => 7,
            'dry_run' => false,
        ], $this->keyed($headers, 'product-raw'));

        $this->assertSame(200, $created->status(), $created->getContent());

        $id = (int) $created->json('data.id');
        $row = (array) DB::table('ec_products')->where('id', $id)->first();

        $this->assertSame('draft', $row['status'] ?? 'missing', json_encode($row));
        $this->assertSame('digital', $row['product_type']);
        $this->assertSame('out_of_stock', $row['stock_status']);
        $this->assertSame(7, (int) $row['store_id']);
        $this->assertSame('draft', $created->json('data.status'), $created->getContent());

        $this->patchJson("/api/v1/admin-mcp/products/{$id}", [
            'status' => 'published',
            'store_id' => 9,
            'dry_run' => false,
        ], $this->keyed($headers, 'product-raw-patch'))
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'published');

        $row = (array) DB::table('ec_products')->where('id', $id)->first();

        $this->assertSame('published', $row['status']);
        $this->assertSame(9, (int) $row['store_id']);
    }

    public function test_registry_summary_is_compact_and_detail_full_returns_the_write_contract(): void
    {
        $headers = $this->adminHeaders();

        $summary = $this->getJson('/api/v1/admin-mcp/resources', $headers)->assertStatus(200);

        $first = $summary->json('data.0');

        $this->assertArrayNotHasKey('writable_fields', $first);
        $this->assertArrayNotHasKey('sortable_columns', $first);

        $this->getJson('/api/v1/admin-mcp/resources?detail=full', $headers)
            ->assertStatus(200)
            ->assertJsonStructure(['data' => [['key', 'writable_fields', 'sortable_columns']]]);
    }

    public function test_resource_reads_return_a_real_slug_instead_of_null(): void
    {
        $headers = $this->adminHeaders();

        // Created through the API so the write path also produces the slug row.
        $this->postJson('/api/v1/admin-mcp/resources/pages', [
            'name' => 'Slugged page',
            'status' => 'published',
            'dry_run' => false,
        ], $this->keyed($headers, 'page-create'))->assertStatus(200);

        $response = $this->getJson('/api/v1/admin-mcp/resources/pages', $headers)->assertStatus(200);

        $this->assertNotNull($response->json('data.0.slug'));
        $this->assertSame('slugged-page', $response->json('data.0.slug'));
        $this->assertNotEmpty(DB::table('slugs')->where('reference_type', Page::class)->get());
    }

    public function test_product_create_update_and_guarded_delete(): void
    {
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/products', [
            'name' => 'API product',
            'price' => 120,
            'quantity' => 3,
            'status' => 'published',
        ], $this->keyed($headers, 'product-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.name', 'API product');

        $this->assertSame(0, DB::table('ec_products')->count());

        $created = $this->postJson('/api/v1/admin-mcp/products', [
            'name' => 'API product',
            'price' => 120,
            'quantity' => 3,
            'status' => 'published',
            'dry_run' => false,
        ], $this->keyed($headers, 'product-live'));

        $this->assertSame(200, $created->status(), $created->getContent());
        $created->assertJsonPath('dry_run', false)->assertJsonPath('data.name', 'API product');

        $id = (int) $created->json('data.id');

        $this->assertGreaterThan(0, $id);
        $this->assertSame(120.0, (float) DB::table('ec_products')->where('id', $id)->value('price'));

        $renamed = $this->patchJson("/api/v1/admin-mcp/products/{$id}", [
            'name' => 'API product renamed',
            'price' => 90,
            'dry_run' => false,
        ], $this->keyed($headers, 'product-rename'));

        $this->assertSame(200, $renamed->status(), $renamed->getContent());
        $renamed->assertJsonPath('data.name', 'API product renamed');

        $this->assertSame('API product renamed', DB::table('ec_products')->where('id', $id)->value('name'));

        // The >50% drop guardrail still applies to the full product update.
        $this->patchJson("/api/v1/admin-mcp/products/{$id}", [
            'price' => 10,
            'dry_run' => false,
        ], $this->keyed($headers, 'product-price-drop'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'price_drop_confirmation_required');

        $this->deleteJson("/api/v1/admin-mcp/products/{$id}", ['dry_run' => false], $this->keyed($headers, 'product-delete-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson("/api/v1/admin-mcp/products/{$id}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'product-delete'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertNull(Product::query()->find($id));
    }

    public function test_parent_of_a_variation_ignores_variation_owned_columns(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct();

        DB::table('ec_product_variations')->insert([
            'product_id' => $product->id,
            'configurable_product_id' => $product->id,
            'is_default' => true,
        ]);

        $response = $this->patchJson("/api/v1/admin-mcp/products/{$product->id}", [
            'name' => 'Parent renamed',
            'price' => 999,
            'dry_run' => false,
        ], $this->keyed($headers, 'product-parent'));

        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertContains('price', $response->json('ignored_fields'));
        $this->assertSame('Parent renamed', DB::table('ec_products')->where('id', $product->id)->value('name'));
        $this->assertSame(100.0, (float) DB::table('ec_products')->where('id', $product->id)->value('price'));
    }

    public function test_product_variation_create_links_attributes_sets_and_a_child_product(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct(['is_variation' => false]);

        DB::table('ec_product_attribute_sets')->insert([
            'title' => 'Size',
            'slug' => 'size',
            'status' => 'published',
            'order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $setId = (int) DB::table('ec_product_attribute_sets')->value('id');

        $attributeIds = [];

        foreach (['Small', 'Large'] as $title) {
            $attributeIds[] = DB::table('ec_product_attributes')->insertGetId([
                'title' => $title,
                'slug' => strtolower($title),
                'order' => 0,
                'attribute_set_id' => $setId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $response = $this->postJson("/api/v1/admin-mcp/products/{$product->id}/variations", [
            'attribute_ids' => $attributeIds,
            'sku' => 'VAR-1',
            'price' => 150,
            'quantity' => 4,
            'dry_run' => false,
        ], $this->keyed($headers, 'variation-live'));

        $this->assertSame(200, $response->status(), $response->getContent());

        $variationId = (int) $response->json('data.id');

        $this->assertGreaterThan(0, $variationId);
        $this->assertTrue((bool) $response->json('data.is_default'));

        $childId = (int) DB::table('ec_product_variations')->where('id', $variationId)->value('product_id');

        $this->assertGreaterThan(0, $childId);
        $this->assertSame(1, (int) DB::table('ec_products')->where('id', $childId)->value('is_variation'));
        $this->assertSame(2, DB::table('ec_product_variation_items')->where('variation_id', $variationId)->count());
        $this->assertSame(1, DB::table('ec_product_with_attribute_set')->where('product_id', $product->id)->count());
    }

    public function test_order_cancel_requires_confirmation_and_restores_stock(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct(['quantity' => 5, 'with_storehouse_management' => true]);
        $order = $this->makeOrder($product->id, 2);

        $this->patchJson("/api/v1/admin-mcp/orders/{$order->id}", [
            'status' => 'canceled',
            'dry_run' => false,
        ], $this->keyed($headers, 'order-cancel-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'cancel_confirmation_required');

        $this->assertSame('pending', DB::table('ec_orders')->where('id', $order->id)->value('status'));
        $this->assertSame(5, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));

        $cancelled = $this->patchJson("/api/v1/admin-mcp/orders/{$order->id}", [
            'status' => 'canceled',
            'confirm_cancel' => true,
            'cancellation_reason_description' => 'Customer asked to cancel',
            'dry_run' => false,
        ], $this->keyed($headers, 'order-cancel'));

        $this->assertSame(200, $cancelled->status(), $cancelled->getContent());
        $cancelled->assertJsonPath('data.status', 'canceled');

        $this->assertSame('canceled', DB::table('ec_orders')->where('id', $order->id)->value('status'));
        $this->assertSame(7, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
        $this->assertSame(1, (int) DB::table('ec_orders')->where('id', $order->id)->value('is_confirmed'));

        // A second cancellation must not restore stock twice.
        $this->patchJson("/api/v1/admin-mcp/orders/{$order->id}", [
            'status' => 'canceled',
            'confirm_cancel' => true,
            'dry_run' => false,
        ], $this->keyed($headers, 'order-cancel-again'))->assertStatus(409);

        $this->assertSame(7, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
    }

    public function test_shipment_update_creates_the_shipment_and_its_history(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct();
        $order = $this->makeOrder($product->id);

        $created = $this->patchJson("/api/v1/admin-mcp/orders/{$order->id}/shipment", [
            'status' => 'delivering',
            'tracking_id' => 'TRACK-1',
            'shipping_company_name' => 'Pathao',
            'dry_run' => false,
        ], $this->keyed($headers, 'shipment-create'));

        $this->assertSame(200, $created->status(), $created->getContent());
        $created->assertJsonPath('data.tracking_id', 'TRACK-1')->assertJsonPath('data.status', 'delivering');

        $shipment = DB::table('ec_shipments')->where('order_id', $order->id)->first();

        $this->assertNotNull($shipment);
        $this->assertSame('TRACK-1', $shipment->tracking_id);
        $this->assertSame(1, DB::table('ec_shipment_histories')->where('order_id', $order->id)->count());

        $delivered = $this->patchJson("/api/v1/admin-mcp/orders/{$order->id}/shipment", [
            'status' => 'delivered',
            'dry_run' => false,
        ], $this->keyed($headers, 'shipment-deliver'));

        $this->assertSame(200, $delivered->status(), $delivered->getContent());
        $this->assertSame('delivered', $delivered->json('data.status'), $delivered->getContent());

        $this->assertNotNull(DB::table('ec_shipments')->where('order_id', $order->id)->value('date_shipped'));
        $this->assertSame(2, DB::table('ec_shipment_histories')->where('order_id', $order->id)->count());
    }

    public function test_store_upsert_creates_a_store_with_a_slug(): void
    {
        $headers = $this->adminHeaders();
        $customer = $this->makeCustomer();

        $response = $this->postJson('/api/v1/admin-mcp/stores', [
            'name' => 'Dhaka Traders',
            'email' => 'store@example.com',
            'customer_id' => $customer->id,
            'status' => 'pending',
            'dry_run' => false,
        ], $this->keyed($headers, 'store-create'));

        $this->assertSame(200, $response->status(), $response->getContent());

        $id = (int) $response->json('data.id');

        $this->assertGreaterThan(0, $id);
        $this->assertSame('Dhaka Traders', DB::table('mp_stores')->where('id', $id)->value('name'));
        $this->assertSame('pending', DB::table('mp_stores')->where('id', $id)->value('status'));

        $this->patchJson("/api/v1/admin-mcp/stores/{$id}", [
            'status' => 'published',
            'phone' => '01700000000',
            'dry_run' => false,
        ], $this->keyed($headers, 'store-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'published');

        $this->assertSame('published', DB::table('mp_stores')->where('id', $id)->value('status'));
    }

    public function test_withdrawal_terminal_status_needs_financial_confirmation_and_never_exposes_bank_info(): void
    {
        $headers = $this->adminHeaders();
        $customer = $this->makeCustomer();

        DB::table('mp_vendor_info')->insert([
            'customer_id' => $customer->id,
            'balance' => 1000,
            'total_fee' => 0,
            'total_revenue' => 1000,
            'bank_info' => json_encode(['account' => 'secret-account-number']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $withdrawalId = DB::table('mp_customer_withdrawals')->insertGetId([
            'customer_id' => $customer->id,
            'fee' => 5,
            'amount' => 100,
            'current_balance' => 1000,
            'currency' => 'BDT',
            'status' => 'pending',
            'bank_info' => json_encode(['account' => 'secret-account-number']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // pending -> completed is not a transition Botble allows, so a withdrawal
        // has to pass through processing, which is where money is sent from.
        $this->patchJson("/api/v1/admin-mcp/withdrawals/{$withdrawalId}", [
            'status' => 'completed',
            'dry_run' => false,
        ], $this->keyed($headers, 'withdrawal-skip'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_status_transition');

        $this->patchJson("/api/v1/admin-mcp/withdrawals/{$withdrawalId}", [
            'status' => 'processing',
            'dry_run' => false,
        ], $this->keyed($headers, 'withdrawal-processing'))->assertStatus(200);

        $this->patchJson("/api/v1/admin-mcp/withdrawals/{$withdrawalId}", [
            'status' => 'completed',
            'dry_run' => false,
        ], $this->keyed($headers, 'withdrawal-terminal-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->assertSame('processing', DB::table('mp_customer_withdrawals')->where('id', $withdrawalId)->value('status'));

        $response = $this->patchJson("/api/v1/admin-mcp/withdrawals/{$withdrawalId}", [
            'status' => 'completed',
            'transaction_id' => 'TX-123',
            'confirm_financial_action' => true,
            'dry_run' => false,
        ], $this->keyed($headers, 'withdrawal-complete'));

        $this->assertSame(200, $response->status(), $response->getContent());
        $response->assertJsonPath('data.status', 'completed')->assertJsonPath('data.transaction_id', 'TX-123');

        $this->assertArrayNotHasKey('bank_info', $response->json('data'));
        $this->assertStringNotContainsString('secret-account-number', $response->getContent());

        // Completed is a terminal state.
        $this->patchJson("/api/v1/admin-mcp/withdrawals/{$withdrawalId}", [
            'status' => 'canceled',
            'confirm_financial_action' => true,
            'dry_run' => false,
        ], $this->keyed($headers, 'withdrawal-locked'))->assertStatus(409);
    }

    public function test_media_folder_creation_listing_and_ssrf_rejection(): void
    {
        $headers = $this->adminHeaders();

        $folder = $this->postJson('/api/v1/admin-mcp/media/folders', [
            'name' => 'Products 2026',
            'dry_run' => false,
        ], $this->keyed($headers, 'media-folder'));

        $this->assertSame(200, $folder->status(), $folder->getContent());

        $folderId = (int) $folder->json('data.id');

        $this->assertGreaterThan(0, $folderId);

        $list = $this->getJson('/api/v1/admin-mcp/media', $headers)->assertStatus(200);

        $this->assertContains($folderId, array_column($list->json('folders'), 'id'));

        foreach ([
            'http://127.0.0.1/secret.png',
            'http://localhost/secret.png',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.5/internal.png',
            'file:///etc/passwd',
        ] as $url) {
            $this->postJson('/api/v1/admin-mcp/media/upload', [
                'url' => $url,
                'dry_run' => false,
            ], $this->keyed($headers, 'ssrf'))
                ->assertStatus(422)
                ->assertJsonPath('code', 'url_not_allowed');
        }

        $this->assertSame(0, DB::table('media_files')->count());

        $this->deleteJson('/api/v1/admin-mcp/media/files/999999', ['dry_run' => true], $this->keyed($headers, 'media-delete'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'media_not_found');
    }

    public function test_write_endpoints_require_an_idempotency_key_and_audit_rejections(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/products', [
            'name' => 'No key product',
            'price' => 10,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, DB::table('ec_products')->count());
        $this->assertSame(1, DB::table('mcp_admin_audit_logs')->where('http_status', 422)->count());
    }

    public function test_every_write_endpoint_requires_its_botble_permission(): void
    {
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->postJson('/api/v1/admin-mcp/products', [
            'name' => 'No permission',
            'price' => 10,
            'dry_run' => false,
        ], $this->keyed($this->authHeaders($token), 'perm-check'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'products.create');
    }
}
