<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class FlashSaleApiTest extends TestCase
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

    protected function makeSale(array $overrides = []): int
    {
        return (int) DB::table('ec_flash_sales')->insertGetId(array_merge([
            'name' => 'Eid sale',
            'end_date' => now()->addDays(7)->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function salePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Eid sale '.uniqid(),
            'end_date' => now()->addDays(10)->toDateString(),
            'status' => 'published',
            'dry_run' => false,
        ], $overrides);
    }

    public function test_the_sale_list_needs_its_permission_and_reports_dates(): void
    {
        $this->makeSale(['name' => 'Live sale']);
        $this->makeSale(['name' => 'Old sale', 'end_date' => now()->subDays(3)->toDateString()]);

        $this->getJson('/api/v1/admin-mcp/flash-sales', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['id', 'name', 'end_date', 'status', 'expired', 'is_available', 'products_count']]]);

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/flash-sales', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'flash-sale.index');
    }

    public function test_the_expired_filter_splits_the_list(): void
    {
        $this->makeSale(['name' => 'Live sale']);
        $this->makeSale(['name' => 'Old sale', 'end_date' => now()->subDays(3)->toDateString()]);

        $headers = $this->adminHeaders();

        $this->getJson('/api/v1/admin-mcp/flash-sales?expired=1', $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Old sale')
            ->assertJsonPath('data.0.expired', true);

        $this->getJson('/api/v1/admin-mcp/flash-sales?expired=0', $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Live sale');
    }

    public function test_a_sale_create_needs_idempotency_and_writes_its_products(): void
    {
        $product = $this->makeProduct(['name' => 'Flash product', 'price' => 500]);
        $headers = $this->adminHeaders();

        $payload = $this->salePayload([
            'products' => [
                ['id' => $product->id, 'price' => 400, 'quantity' => 20],
            ],
        ]);

        $this->postJson('/api/v1/admin-mcp/flash-sales', $payload, $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->postJson('/api/v1/admin-mcp/flash-sales', array_merge($payload, ['dry_run' => true]), $this->keyed($headers, 'sale-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.products.0.price', 400);

        $this->assertSame(0, DB::table('ec_flash_sales')->count());
        $this->assertSame(0, DB::table('ec_flash_sale_products')->count());

        $created = $this->postJson('/api/v1/admin-mcp/flash-sales', $payload, $this->keyed($headers, 'sale-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.products.0.id', $product->id)
            ->assertJsonPath('data.products.0.quantity', 20);

        $saleId = (int) $created->json('data.id');

        $this->assertDatabaseHas('ec_flash_sale_products', [
            'flash_sale_id' => $saleId,
            'product_id' => $product->id,
            'quantity' => 20,
        ]);
    }

    public function test_a_sale_rejects_a_product_that_does_not_exist(): void
    {
        $this->postJson('/api/v1/admin-mcp/flash-sales', $this->salePayload([
            'products' => [
                ['id' => 99999, 'price' => 10, 'quantity' => 1],
            ],
        ]), $this->keyed($this->adminHeaders(), 'sale-bad-product'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('products.0.id');

        $this->assertSame(0, DB::table('ec_flash_sales')->count());
    }

    public function test_updating_a_sale_keeps_the_sold_counter(): void
    {
        $product = $this->makeProduct(['name' => 'Counter product', 'price' => 500]);
        $saleId = $this->makeSale();
        $headers = $this->adminHeaders();

        DB::table('ec_flash_sale_products')->insert([
            'flash_sale_id' => $saleId,
            'product_id' => $product->id,
            'price' => 400,
            'quantity' => 10,
            'sold' => 6,
        ]);

        $this->patchJson('/api/v1/admin-mcp/flash-sales/'.$saleId, [
            'name' => 'Eid sale, extended',
            'products' => [
                ['id' => $product->id, 'price' => 380, 'quantity' => 12],
            ],
            'dry_run' => false,
        ], $this->keyed($headers, 'sale-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Eid sale, extended')
            ->assertJsonPath('data.products.0.price', 380)
            ->assertJsonPath('data.products.0.sold', 6);

        // The panel detaches and re-attaches, which zeroes `sold`; this API syncs instead.
        $this->assertSame(6, (int) DB::table('ec_flash_sale_products')
            ->where('flash_sale_id', $saleId)
            ->where('product_id', $product->id)
            ->value('sold'));
    }

    public function test_the_sale_detail_lists_the_products(): void
    {
        $product = $this->makeProduct(['name' => 'Detail product', 'price' => 500]);
        $saleId = $this->makeSale();

        DB::table('ec_flash_sale_products')->insert([
            'flash_sale_id' => $saleId,
            'product_id' => $product->id,
            'price' => 450,
            'quantity' => 5,
            'sold' => 1,
        ]);

        $this->getJson('/api/v1/admin-mcp/flash-sales/'.$saleId, $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.products.0.name', 'Detail product')
            ->assertJsonPath('data.products_count', 1);
    }

    public function test_deleting_a_sale_needs_confirmation_and_detaches_its_products(): void
    {
        $product = $this->makeProduct(['name' => 'Delete product', 'price' => 500]);
        $saleId = $this->makeSale();
        $headers = $this->adminHeaders();

        DB::table('ec_flash_sale_products')->insert([
            'flash_sale_id' => $saleId,
            'product_id' => $product->id,
            'price' => 450,
            'quantity' => 5,
            'sold' => 0,
        ]);

        $this->deleteJson('/api/v1/admin-mcp/flash-sales/'.$saleId, ['dry_run' => false], $this->keyed($headers, 'sale-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/flash-sales/'.$saleId, [], $this->keyed($headers, 'sale-del-dry'))
            ->assertStatus(200)
            ->assertJsonPath('before.products_count', 1);

        $this->assertSame(1, DB::table('ec_flash_sales')->count());

        $this->deleteJson('/api/v1/admin-mcp/flash-sales/'.$saleId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'sale-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_flash_sales')->count());
        $this->assertSame(0, DB::table('ec_flash_sale_products')->count());
    }

    public function test_a_missing_sale_is_a_404(): void
    {
        $this->getJson('/api/v1/admin-mcp/flash-sales/99999', $this->adminHeaders())
            ->assertStatus(404)
            ->assertJsonPath('code', 'flash_sale_not_found');

        $this->patchJson('/api/v1/admin-mcp/flash-sales/99999', ['name' => 'x'], $this->keyed($this->adminHeaders(), 'sale-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'flash_sale_not_found');
    }
}
