<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

// The plugin intentionally has no composer.json, so its test namespace is not
// in Composer's autoload map. Load the test support classes explicitly.
require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Plan B3: the two order actions that move money — confirming a payment and
 * refunding one.
 *
 * Both need the P0 Auditor pass before they can be called done: the guards, the
 * dry run and one live movement each are covered here, but nothing drives them
 * against a real gateway or a real order in production.
 */
class OrderPaymentApiTest extends TestCase
{
    public function test_confirming_a_payment_requires_the_order_permission(): void
    {
        $orderId = $this->makeOrder();

        $staff = $this->makeAdmin(false, ['products.index' => true]);
        $token = $this->tokenFor($staff, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/orders/'.$orderId.'/confirm-payment', ['dry_run' => false], $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_confirming_a_payment_requires_an_idempotency_key(): void
    {
        $orderId = $this->makeOrder();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/orders/'.$orderId.'/confirm-payment', ['dry_run' => false], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');
    }

    public function test_confirming_a_payment_dry_run_writes_nothing(): void
    {
        $orderId = $this->makeOrder();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/confirm-payment',
            [],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'confirm-payment-dry'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.status', 'pending')
            ->assertJsonPath('after.status', 'processing')
            ->assertJsonPath('after.payment_status', 'completed');

        $this->assertSame('pending', DB::table('ec_orders')->where('id', $orderId)->value('status'));
        $this->assertSame('pending', DB::table('payments')->value('status'));
    }

    public function test_confirming_a_payment_live_needs_the_financial_confirmation(): void
    {
        $orderId = $this->makeOrder();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/confirm-payment',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'confirm-payment-no-confirm'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->assertSame('pending', DB::table('ec_orders')->where('id', $orderId)->value('status'));
    }

    public function test_confirming_a_payment_live_advances_the_order_and_the_payment(): void
    {
        $orderId = $this->makeOrder();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/confirm-payment',
            ['dry_run' => false, 'confirm_financial_action' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'confirm-payment-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('payment_confirmed_by_helper', true)
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.payment_status', 'completed');

        $this->assertSame('processing', DB::table('ec_orders')->where('id', $orderId)->value('status'));
        $this->assertSame('completed', DB::table('payments')->value('status'));
    }

    public function test_a_missing_order_is_a_404(): void
    {
        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/999999/confirm-payment',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'confirm-payment-missing'])
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_refunding_an_order_without_a_payment_row_is_refused(): void
    {
        $orderId = $this->makeOrder(withPayment: false);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/refund',
            ['refund_amount' => 10],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'refund-no-payment'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'cannot_found_payment_for_this_order');
    }

    public function test_a_refund_above_the_paid_amount_is_refused(): void
    {
        $orderId = $this->makeOrder(paymentAmount: 100);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/refund',
            ['refund_amount' => 150],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'refund-too-much'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'refund_amount_invalid')
            ->assertJsonPath('refundable_amount', 100);
    }

    public function test_a_refund_cannot_restock_more_units_than_the_order_has(): void
    {
        $orderId = $this->makeOrder(quantity: 2);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $productId = (int) DB::table('ec_order_product')->value('product_id');

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/refund',
            ['refund_amount' => 10, 'products' => [$productId => 3]],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'refund-too-many-units'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'number_of_products_invalid')
            ->assertJsonPath('remaining', 2);
    }

    public function test_a_refund_dry_run_writes_nothing(): void
    {
        $orderId = $this->makeOrder(paymentAmount: 100, quantity: 2);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $productId = (int) DB::table('ec_order_product')->value('product_id');

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/refund',
            ['refund_amount' => 40, 'products' => [$productId => 1]],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'refund-dry'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.payment_refunded_amount', 0)
            ->assertJsonPath('after.payment_refunded_amount', 40);

        $this->assertSame(0.0, (float) DB::table('payments')->value('refunded_amount'));
        $this->assertSame(0, (int) DB::table('ec_order_product')->value('restock_quantity'));
        $this->assertSame(0, DB::table('ec_order_histories')->count());
    }

    public function test_a_live_refund_needs_the_financial_confirmation(): void
    {
        $orderId = $this->makeOrder(paymentAmount: 100);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/refund',
            ['refund_amount' => 40, 'dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'refund-no-confirm'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->assertSame(0.0, (float) DB::table('payments')->value('refunded_amount'));
    }

    public function test_a_live_refund_moves_the_money_and_restocks(): void
    {
        $orderId = $this->makeOrder(paymentAmount: 100, quantity: 3);

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $productId = (int) DB::table('ec_order_product')->value('product_id');
        $quantityBefore = (int) DB::table('ec_products')->where('id', $productId)->value('quantity');

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/refund',
            ['refund_amount' => 100, 'refund_note' => 'Damaged in transit', 'products' => [$productId => 2], 'dry_run' => false, 'confirm_financial_action' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'refund-live'])
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('after.payment_refunded_amount', 100)
            ->assertJsonPath('after.payment_status', 'refunded');

        $payment = DB::table('payments')->first();
        $this->assertSame(100.0, (float) $payment->refunded_amount);
        $this->assertSame('refunded', $payment->status);
        $this->assertSame('Damaged in transit', $payment->refund_note);

        $this->assertSame(2, (int) DB::table('ec_order_product')->value('restock_quantity'));
        $this->assertSame($quantityBefore + 2, (int) DB::table('ec_products')->where('id', $productId)->value('quantity'));

        $history = DB::table('ec_order_histories')->first();
        $this->assertNotNull($history);
        $this->assertSame('refund', $history->action);
    }

    public function test_a_read_only_token_cannot_confirm_a_payment(): void
    {
        $orderId = $this->makeOrder();

        $admin = $this->makeAdmin(true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->postJson(
            '/api/v1/admin-mcp/orders/'.$orderId.'/confirm-payment',
            ['dry_run' => false],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'read-only-confirm'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    protected function makeOrder(
        bool $withPayment = true,
        float $paymentAmount = 100,
        int $quantity = 1
    ): int {
        $product = $this->makeProduct(['quantity' => 5]);

        $paymentId = null;

        if ($withPayment) {
            $paymentId = DB::table('payments')->insertGetId([
                'amount' => $paymentAmount,
                'refunded_amount' => 0,
                'currency' => 'BDT',
                // A channel the refund helper can resolve; anything null makes the
                // gateway-support check impossible and the API refuses on purpose.
                'payment_channel' => 'cod',
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $orderId = DB::table('ec_orders')->insertGetId([
            'code' => 'ORDER-'.uniqid(),
            'status' => 'pending',
            'user_id' => 0,
            'amount' => $paymentAmount,
            'sub_total' => $paymentAmount,
            'is_confirmed' => 0,
            'is_finished' => 0,
            'payment_id' => $paymentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($withPayment) {
            DB::table('payments')->where('id', $paymentId)->update(['order_id' => $orderId]);
        }

        DB::table('ec_order_product')->insert([
            'order_id' => $orderId,
            'product_id' => $product->id,
            'product_name' => 'Test product',
            'qty' => $quantity,
            'price' => $paymentAmount,
            'restock_quantity' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $orderId;
    }
}
