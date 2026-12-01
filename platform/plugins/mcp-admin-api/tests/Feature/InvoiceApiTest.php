<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Ecommerce\Models\Order;
use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class InvoiceApiTest extends TestCase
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

    /**
     * A finished order with a shipping address, one product line and a completed
     * payment — the shape InvoiceHelper::store() expects.
     */
    protected function makeFinishedOrder(): Order
    {
        $productId = (int) DB::table('ec_products')->insertGetId([
            'name' => 'Invoiced product',
            'sku' => 'SKU-'.uniqid(),
            'price' => 100,
            'quantity' => 5,
            'stock_status' => 'in_stock',
            'with_storehouse_management' => true,
            'allow_checkout_when_out_of_stock' => false,
            'is_variation' => false,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = (int) DB::table('ec_orders')->insertGetId([
            'code' => 'ORD-'.uniqid(),
            'status' => 'completed',
            'user_id' => 0,
            'amount' => 200,
            'sub_total' => 200,
            'tax_amount' => 0,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'payment_fee' => 0,
            'is_confirmed' => true,
            'is_finished' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_order_product')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name' => 'Invoiced product',
            'qty' => 2,
            'price' => 100,
            'tax_amount' => 0,
            'options' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_order_addresses')->insert([
            'order_id' => $orderId,
            'type' => 'shipping_address',
            'name' => 'Nadia Rahman',
            'email' => 'nadia@example.com',
            'phone' => '01711111111',
            'country' => 'US',
            'state' => 'California',
            'city' => 'Los Angeles',
            'address' => '12 Sunset Boulevard',
            'zip_code' => '90001',
        ]);

        $paymentId = (int) DB::table('payments')->insertGetId([
            'order_id' => $orderId,
            'payment_channel' => 'cod',
            'status' => 'completed',
            'amount' => 200,
            'currency' => 'USD',
            'user_id' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // InvoiceHelper::store() copies the payment status onto the invoice, through
        // the order's own payment relation.
        DB::table('ec_orders')->where('id', $orderId)->update(['payment_id' => $paymentId]);

        return Order::query()->findOrFail($orderId);
    }

    public function test_the_invoice_list_needs_its_botble_permission(): void
    {
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/invoices', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'ecommerce.invoice.index');
    }

    public function test_the_list_and_the_detail_return_the_panel_rows(): void
    {
        $order = $this->makeFinishedOrder();
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($headers, 'inv-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.generated', 1);

        $invoiceId = (int) DB::table('ec_invoices')->where('reference_id', $order->id)->value('id');

        $list = $this->getJson('/api/v1/admin-mcp/invoices?search=INV-', $headers)
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $invoiceId);

        $this->assertSame('Nadia Rahman', $list->json('data.0.customer_name'));

        $this->getJson('/api/v1/admin-mcp/invoices/'.$invoiceId, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $invoiceId)
            ->assertJsonPath('data.items.0.name', 'Invoiced product')
            ->assertJsonPath('data.items.0.qty', 2);

        $this->getJson('/api/v1/admin-mcp/invoices/999999', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'invoice_not_found');
    }

    public function test_generation_needs_an_idempotency_key_permission_and_dry_run_writes_nothing(): void
    {
        $this->makeFinishedOrder();

        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $noPermission = $this->makeAdmin(superUser: false);
        $this->app['auth']->forgetGuards();
        $token = $this->tokenFor($noPermission, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($this->authHeaders($token), 'inv-perm'))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.invoice.edit');

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => true], $this->keyed($headers, 'inv-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.would_generate', 1);

        $this->assertSame(0, DB::table('ec_invoices')->count());
    }

    public function test_a_live_generation_builds_the_invoice_and_its_items_from_the_order(): void
    {
        $order = $this->makeFinishedOrder();

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($this->adminHeaders(), 'inv-build'))
            ->assertStatus(200)
            ->assertJsonPath('data.generated', 1);

        $invoice = DB::table('ec_invoices')->where('reference_id', $order->id)->first();

        $this->assertNotNull($invoice);
        $this->assertStringStartsWith('INV-', (string) $invoice->code);
        $this->assertSame((float) 200, (float) $invoice->amount);
        $this->assertSame('Nadia Rahman', $invoice->customer_name);
        $this->assertSame('completed', $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame(1, DB::table('ec_invoice_items')->where('invoice_id', $invoice->id)->count());
    }

    public function test_a_second_generation_finds_nothing_to_do(): void
    {
        $this->makeFinishedOrder();
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($headers, 'inv-first'))
            ->assertStatus(200)
            ->assertJsonPath('data.generated', 1);

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($headers, 'inv-second'))
            ->assertStatus(200)
            ->assertJsonPath('data.generated', 0)
            ->assertJsonPath('data.invoice_codes', []);

        $this->assertSame(1, DB::table('ec_invoices')->count());
    }

    public function test_an_unfinished_order_is_not_invoiced(): void
    {
        $order = $this->makeFinishedOrder();
        DB::table('ec_orders')->where('id', $order->id)->update(['is_finished' => false]);

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($this->adminHeaders(), 'inv-unfinished'))
            ->assertStatus(200)
            ->assertJsonPath('data.generated', 0);

        $this->assertSame(0, DB::table('ec_invoices')->count());
    }

    public function test_deleting_an_invoice_needs_confirmation_and_removes_its_items(): void
    {
        $this->makeFinishedOrder();
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($headers, 'inv-for-delete'))
            ->assertStatus(200);

        $invoiceId = (int) DB::table('ec_invoices')->value('id');

        $this->deleteJson('/api/v1/admin-mcp/invoices/'.$invoiceId, ['dry_run' => false], $this->keyed($headers, 'inv-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/invoices/'.$invoiceId, [], $this->keyed($headers, 'inv-del-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->assertSame(1, DB::table('ec_invoices')->count());

        $this->deleteJson('/api/v1/admin-mcp/invoices/'.$invoiceId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'inv-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_invoices')->count());
        $this->assertSame(0, DB::table('ec_invoice_items')->count());
    }

    public function test_deleting_an_invoice_needs_the_destroy_permission(): void
    {
        $this->makeFinishedOrder();
        $this->postJson('/api/v1/admin-mcp/invoices/generate', ['dry_run' => false], $this->keyed($this->adminHeaders(), 'inv-owner'))
            ->assertStatus(200);

        $invoiceId = (int) DB::table('ec_invoices')->value('id');

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->deleteJson('/api/v1/admin-mcp/invoices/'.$invoiceId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($this->authHeaders($token), 'inv-del-perm'))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.invoice.destroy');

        $this->assertSame(1, DB::table('ec_invoices')->count());
    }
}
