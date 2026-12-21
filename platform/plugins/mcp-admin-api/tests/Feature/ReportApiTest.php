<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class ReportApiTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    protected function headers(?array $abilities = null): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, $abilities ?? ['mcp:read', 'mcp:write']));
    }

    /**
     * @return array<string, string>
     */
    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function makeFinishedOrder(int $productId, int $qty = 3, bool $paid = true): int
    {
        $orderId = (int) DB::table('ec_orders')->insertGetId([
            'code' => 'ORD-'.uniqid(),
            'status' => 'completed',
            'user_id' => 0,
            'amount' => 300,
            'sub_total' => 300,
            'is_confirmed' => true,
            'is_finished' => true,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($paid) {
            $paymentId = (int) DB::table('payments')->insertGetId([
                'amount' => 300,
                'refunded_amount' => 0,
                'currency' => 'BDT',
                'payment_channel' => 'cod',
                'status' => 'completed',
                'order_id' => $orderId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('ec_orders')->where('id', $orderId)->update(['payment_id' => $paymentId]);
        }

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

        return $orderId;
    }

    public function test_dashboard_reports_the_general_widget_numbers(): void
    {
        $product = $this->makeProduct();
        $this->makeFinishedOrder($product->id);

        $response = $this->getJson('/api/v1/admin-mcp/reports/ecommerce/dashboard', $this->headers());

        $response->assertStatus(200)
            ->assertJsonPath('data.completed_orders', 1)
            ->assertJsonPath('data.out_of_stock_products', 0);

        $this->assertGreaterThan(0, $response->json('data.revenue'));
        $this->assertSame(0, $response->json('data.low_stock_products'));
    }

    public function test_top_selling_products_aggregate_quantity(): void
    {
        $product = $this->makeProduct();
        $this->makeFinishedOrder($product->id, 3);
        $this->makeFinishedOrder($product->id, 2);

        $response = $this->getJson('/api/v1/admin-mcp/reports/ecommerce/top-selling-products', $this->headers());

        $response->assertStatus(200);
        $this->assertSame($product->id, $response->json('data.products.0.id'));
        $this->assertSame(5, $response->json('data.products.0.quantity'));
    }

    public function test_trending_products_count_views_in_the_period(): void
    {
        $product = $this->makeProduct();

        DB::table('ec_product_views')->insert([
            'product_id' => $product->id,
            'date' => now()->toDateString(),
            'views' => 7,
        ]);

        $response = $this->getJson('/api/v1/admin-mcp/reports/ecommerce/trending-products', $this->headers());

        $response->assertStatus(200);
        $this->assertSame($product->id, $response->json('data.products.0.id'));
        $this->assertSame(7, $response->json('data.products.0.views'));
    }

    public function test_recent_orders_list_the_newest_finished_orders(): void
    {
        $product = $this->makeProduct();
        $orderId = $this->makeFinishedOrder($product->id);

        $response = $this->getJson('/api/v1/admin-mcp/reports/ecommerce/recent-orders', $this->headers());

        $response->assertStatus(200);
        $this->assertSame($orderId, $response->json('data.orders.0.id'));
        $this->assertSame('completed', $response->json('data.orders.0.status'));
    }

    public function test_widget_configuration_reads_and_saves_this_admins_selection(): void
    {
        $headers = $this->headers();

        $initial = $this->getJson('/api/v1/admin-mcp/reports/ecommerce/widgets', $headers);
        $initial->assertStatus(200);
        $this->assertArrayHasKey('Botble\Ecommerce\Widgets\RevenueCard', $initial->json('data.available_widgets'));

        $dry = $this->patchJson('/api/v1/admin-mcp/reports/ecommerce/widgets', [
            'widgets' => ['Botble\Ecommerce\Widgets\RevenueCard'],
        ], $this->keyed($headers, 'report-widgets-dry'));

        $dry->assertStatus(200)->assertJsonPath('data.saved', false);

        $live = $this->patchJson('/api/v1/admin-mcp/reports/ecommerce/widgets', [
            'widgets' => ['Botble\Ecommerce\Widgets\RevenueCard'],
            'dry_run' => false,
        ], $this->keyed($headers, 'report-widgets-live'));

        $live->assertStatus(200)
            ->assertJsonPath('data.saved', true)
            ->assertJsonPath('data.widgets.0', 'Botble\Ecommerce\Widgets\RevenueCard');

        $saved = $this->getJson('/api/v1/admin-mcp/reports/ecommerce/widgets', $headers);
        $saved->assertJsonPath('data.selected_widgets.0', 'Botble\Ecommerce\Widgets\RevenueCard');
    }

    public function test_saving_widgets_requires_an_idempotency_key(): void
    {
        $this->patchJson('/api/v1/admin-mcp/reports/ecommerce/widgets', [
            'widgets' => ['Botble\Ecommerce\Widgets\RevenueCard'],
            'dry_run' => false,
        ], $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');
    }

    public function test_analytics_reports_answer_409_when_the_plugin_is_absent(): void
    {
        $headers = $this->headers();

        $this->getJson('/api/v1/admin-mcp/reports/analytics/general', $headers)
            ->assertStatus(409)
            ->assertJsonPath('code', 'analytics_not_configured');

        $this->postJson('/api/v1/admin-mcp/reports/analytics/test-connection', [], $headers)
            ->assertStatus(409)
            ->assertJsonPath('code', 'analytics_not_configured');

        $this->getJson('/api/v1/admin-mcp/reports/analytics/bogus', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'report_not_found');
    }

    public function test_blog_reports_answer_409_when_the_plugin_is_absent(): void
    {
        $this->getJson('/api/v1/admin-mcp/reports/blog', $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'blog_not_installed');
    }

    public function test_reports_require_their_botble_permissions(): void
    {
        $admin = $this->makeAdmin(superUser: false, permissions: ['ecommerce.report.index' => true]);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read']));

        $this->getJson('/api/v1/admin-mcp/reports/ecommerce/dashboard', $headers)->assertStatus(200);

        $this->getJson('/api/v1/admin-mcp/reports/analytics/general', $headers)
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');

        $this->getJson('/api/v1/admin-mcp/reports/blog', $headers)
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_a_scoped_admin_cannot_read_the_reports(): void
    {
        $admin = $this->makeAdmin(superUser: false, permissions: ['products.index' => true]);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read']));

        $this->getJson('/api/v1/admin-mcp/reports/ecommerce/dashboard', $headers)
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }
}
