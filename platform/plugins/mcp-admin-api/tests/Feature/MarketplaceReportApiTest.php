<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class MarketplaceReportApiTest extends TestCase
{
    protected function adminHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, ['mcp:read']));
    }

    protected function makeStore(string $name, array $overrides = []): int
    {
        return (int) DB::table('mp_stores')->insertGetId(array_merge([
            'name' => $name,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeStoreOrder(int $storeId, float $amount, bool $finished = true, array $overrides = []): int
    {
        return (int) DB::table('ec_orders')->insertGetId(array_merge([
            'code' => 'ORD-'.uniqid(),
            'status' => 'completed',
            'user_id' => 0,
            'store_id' => $storeId,
            'amount' => $amount,
            'sub_total' => $amount,
            'is_finished' => $finished,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_reports_need_the_marketplace_reports_permission(): void
    {
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/marketplace/reports', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'marketplace.reports');
    }

    public function test_the_report_index_lists_every_report_with_its_default_window(): void
    {
        $this->getJson('/api/v1/admin-mcp/marketplace/reports', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.date_to', now()->toDateString())
            ->assertJsonStructure(['data' => ['reports' => ['store-growth', 'commissions', 'top-stores', 'product-distribution', 'withdrawal-status']]]);
    }

    public function test_an_unknown_report_is_refused(): void
    {
        $this->getJson('/api/v1/admin-mcp/marketplace/reports/revenue-by-moon', $this->adminHeaders())
            ->assertStatus(404)
            ->assertJsonPath('code', 'report_not_found');
    }

    public function test_store_growth_counts_the_stores_created_in_the_window(): void
    {
        $this->makeStore('Fresh store');
        $this->makeStore('Old store', ['created_at' => now()->subDays(90)]);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/reports/store-growth', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('report', 'store-growth');

        $series = $response->json('data.series.0.data');

        $this->assertSame([1], array_map('intval', $series));
    }

    public function test_a_custom_window_moves_both_dates(): void
    {
        $this->makeStore('Ancient store', ['created_at' => now()->subDays(200)]);

        $this->getJson(
            '/api/v1/admin-mcp/marketplace/reports/store-growth?date_from='.now()->subDays(260)->toDateString().'&date_to='.now()->subDays(150)->toDateString(),
            $this->adminHeaders()
        )
            ->assertStatus(200)
            ->assertJsonPath('data.series.0.data', [1]);
    }

    public function test_the_commission_report_reports_the_rate_and_the_change(): void
    {
        $storeId = $this->makeStore('Commission store');
        $orderId = $this->makeStoreOrder($storeId, 100);

        DB::table('mp_customer_revenues')->insert([
            'customer_id' => 1,
            'order_id' => $orderId,
            'sub_amount' => 100,
            'fee' => 10,
            'amount' => 100,
            'type' => 'add-amount',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/admin-mcp/marketplace/reports/commissions', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.rate', 10)
            ->assertJsonPath('data.total_fee', 10)
            ->assertJsonPath('data.total_amount', 100);
    }

    public function test_an_unfinished_order_does_not_count_towards_commission(): void
    {
        $storeId = $this->makeStore('Pending store');
        $orderId = $this->makeStoreOrder($storeId, 100, false);

        DB::table('mp_customer_revenues')->insert([
            'customer_id' => 1,
            'order_id' => $orderId,
            'fee' => 10,
            'amount' => 100,
            'type' => 'add-amount',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/admin-mcp/marketplace/reports/commissions', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.rate', 0)
            ->assertJsonPath('data.total_fee', 0);
    }

    public function test_top_stores_keep_their_names_and_rank_by_revenue(): void
    {
        $small = $this->makeStore('Small store');
        $big = $this->makeStore('Big store');

        $this->makeStoreOrder($small, 50);
        $this->makeStoreOrder($big, 500);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/reports/top-stores', $this->adminHeaders())
            ->assertStatus(200);

        $stores = $response->json('data.stores');

        $this->assertCount(2, $stores);
        $this->assertSame('Big store', $stores[0]['name']);
        $this->assertSame(500.0, (float) $stores[0]['total_revenue']);
        $this->assertSame('Small store', $stores[1]['name']);
    }

    public function test_product_distribution_counts_products_per_store(): void
    {
        $storeId = $this->makeStore('Product store');

        foreach (['First', 'Second'] as $name) {
            DB::table('ec_products')->insert([
                'name' => $name,
                'sku' => 'SKU-'.uniqid(),
                'price' => 10,
                'quantity' => 1,
                'stock_status' => 'in_stock',
                'is_variation' => false,
                'status' => 'published',
                'store_id' => $storeId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->getJson('/api/v1/admin-mcp/marketplace/reports/product-distribution', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.xaxis.categories', ['Product store'])
            ->assertJsonPath('data.series.0.data', [2]);
    }

    public function test_withdrawal_status_groups_the_withdrawals_of_the_window(): void
    {
        DB::table('mp_customer_withdrawals')->insert([
            [
                'customer_id' => 1,
                'amount' => 40,
                'fee' => 1,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => 2,
                'amount' => 60,
                'fee' => 1,
                'status' => 'completed',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => 3,
                'amount' => 20,
                'fee' => 1,
                'status' => 'pending',
                'created_at' => now()->subDays(120),
                'updated_at' => now()->subDays(120),
            ],
        ]);

        $response = $this->getJson('/api/v1/admin-mcp/marketplace/reports/withdrawal-status', $this->adminHeaders())
            ->assertStatus(200);

        $labels = $response->json('data.labels');

        $this->assertCount(2, $labels);

        // One pending and one completed withdrawal in the window; the third row is
        // outside it. The group order follows the database, so the series is sorted.
        $series = array_map('intval', $response->json('data.series'));
        sort($series);
        $this->assertSame([1, 1], $series);
    }
}
