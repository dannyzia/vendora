<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Botble\Setting\Facades\Setting;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

class VendorOrderLifecycleTest extends TestCase
{
    public function test_confirm_moves_a_pending_order_to_processing(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $paymentId = DB::table('payments')->insertGetId([
            'order_id' => $order,
            'amount' => 150,
            'status' => 'pending',
            'payment_channel' => 'cod',
            'user_id' => 4242,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_orders')->where('id', $order)->update(['payment_id' => $paymentId]);

        $this->patchJson('/api/v1/vendor-mcp/orders/'.$order.'/confirm', [], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.is_confirmed', true);

        $this->assertSame(1, (int) DB::table('ec_orders')->where('id', $order)->value('is_confirmed'));
        $this->assertSame(1, DB::table('ec_order_histories')->where('order_id', $order)->count());

        // The vendor dashboard's postConfirm() zeroes the payment attribution.
        $this->assertSame(0, (int) DB::table('payments')->where('id', $paymentId)->value('user_id'));
    }

    public function test_confirming_twice_is_refused(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['is_confirmed' => true]);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/orders/'.$order.'/confirm', [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'order_already_confirmed');
    }

    public function test_cancel_requires_explicit_confirmation(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/orders/'.$order.'/cancel', ['reason' => 'customer-requested'], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'cancel_confirmation_required');

        $this->assertSame('pending', DB::table('ec_orders')->where('id', $order)->value('status'));
    }

    public function test_cancel_refuses_an_order_that_is_already_finished(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/cancel',
            ['confirm_cancel' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'order_not_cancelable');

        $this->assertSame('completed', DB::table('ec_orders')->where('id', $order)->value('status'));
    }

    public function test_cancel_sets_the_status_and_writes_a_history_row(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/cancel',
            ['confirm_cancel' => true, 'reason' => 'customer-requested'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'canceled');

        $row = DB::table('ec_orders')->where('id', $order)->first();

        $this->assertSame('canceled', $row->status);
        // The reason is stored by OrderHelper::cancelOrder(), not by this plugin.
        $this->assertSame('customer-requested', $row->cancellation_reason);
        $this->assertSame(1, DB::table('ec_order_histories')->where('order_id', $order)->count());
    }

    public function test_shipping_address_can_be_corrected(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/address',
            ['name' => 'Rahim Uddin', 'phone' => '01800000000', 'city' => 'Dhaka', 'address' => '12 Mirpur Road'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.shipping_address.name', 'Rahim Uddin')
            ->assertJsonPath('data.shipping_address.city', 'Dhaka');

        $address = DB::table('ec_order_addresses')
            ->where('order_id', $order)
            ->where('type', 'shipping_address')
            ->first();

        $this->assertNotNull($address);
        $this->assertSame('12 Mirpur Road', $address->address);
    }

    public function test_shipping_address_of_a_cancelled_order_is_read_only(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['status' => 'canceled']);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/address',
            ['name' => 'Should not apply'],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'order_not_editable');

        $this->assertSame(0, DB::table('ec_order_addresses')->where('order_id', $order)->count());
    }

    public function test_resend_confirmation_reports_the_send_result(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $response = $this->postJson('/api/v1/vendor-mcp/orders/'.$order.'/resend-confirmation', [], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.order_id', $order);

        $this->assertArrayHasKey('email_sent', $response->json('data'));
        $this->assertIsBool($response->json('data.email_sent'));
    }

    public function test_cash_on_delivery_needs_a_shipment_first(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/cod-status',
            ['status' => 'completed'],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'shipment_not_found');
    }

    public function test_collected_cash_on_delivery_confirms_the_order_payment(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        DB::table('ec_shipments')->insert([
            'order_id' => $order,
            'status' => 'picking',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentId = DB::table('payments')->insertGetId([
            'order_id' => $order,
            'amount' => 150,
            'status' => 'pending',
            'payment_channel' => 'cod',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Order::payment() resolves through ec_orders.payment_id, exactly as checkout sets it.
        DB::table('ec_orders')->where('id', $order)->update(['payment_id' => $paymentId]);

        // Confirm the payment is a payment-plugin path; enable it as it is on the site.
        DB::table('settings')->updateOrInsert(
            ['key' => 'activated_plugins'],
            ['value' => json_encode(['ecommerce', 'marketplace', 'payment', 'mcp-vendor-api']), 'created_at' => now(), 'updated_at' => now()]
        );
        app(SettingStore::class)->load(true);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/cod-status',
            ['status' => 'completed'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.cod_status', 'completed')
            ->assertJsonPath('data.payment_confirmed', true);

        $this->assertSame('completed', DB::table('payments')->where('id', $paymentId)->value('status'));
        $this->assertSame(1, DB::table('ec_shipment_histories')->where('order_id', $order)->count());

        // The payment and its order history stay unattributed: payments.user_id belongs
        // to the paying customer, not to the vendor recording the COD settlement, and a
        // vendor key is a customer id. The vendor is on the shipment history row, with
        // its own user_type.
        $this->assertSame(0, (int) DB::table('payments')->where('id', $paymentId)->value('user_id'));
        $this->assertSame(0, (int) DB::table('ec_order_histories')->where('order_id', $order)->value('user_id'));
        $this->assertSame(
            (int) $vendor->getKey(),
            (int) DB::table('ec_shipment_histories')->where('order_id', $order)->value('user_id')
        );
    }

    public function test_returns_are_scoped_to_the_store(): void
    {
        [$vendorA, $storeA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();

        $orderA = $this->makeOrder($storeA);
        $orderB = $this->makeOrder($storeB);

        $returnA = $this->makeReturn($storeA, $orderA);
        $returnB = $this->makeReturn($storeB, $orderB);

        $token = $this->tokenFor($vendorA, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/returns', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $returnA);

        $this->getJson('/api/v1/vendor-mcp/returns/'.$returnB, $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'return_not_found');
    }

    public function test_completing_a_return_restocks_the_items_once(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $product = $this->makeProduct($store, ['quantity' => 5, 'with_storehouse_management' => true]);
        $return = $this->makeReturn($store, $order, ['return_status' => 'processing']);

        DB::table('ec_order_return_items')->insert([
            'order_return_id' => $return,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'qty' => 2,
            'price' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson(
            '/api/v1/vendor-mcp/returns/'.$return,
            ['return_status' => 'completed', 'description' => 'Checked and restocked'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.return_status', 'completed');

        $this->assertSame(7, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));

        // completed is terminal: a second change must not restock again.
        $this->patchJson(
            '/api/v1/vendor-mcp/returns/'.$return,
            ['return_status' => 'pending'],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'return_status_locked');

        $this->assertSame(7, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
    }

    public function test_withdrawal_can_be_read_and_cancelled_while_pending(): void
    {
        [$vendor] = $this->makeVendor([], 100);
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:write']);

        $created = $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 40], $this->authHeaders($token))
            ->assertStatus(201);

        $id = (int) $created->json('data.id');

        $this->getJson('/api/v1/vendor-mcp/withdrawals/'.$id, $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.status', 'pending');

        $this->patchJson('/api/v1/vendor-mcp/withdrawals/'.$id, ['cancel' => true], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'canceled');

        // Creating a request deducts amount + fee; the Withdrawal model refunds both when
        // a pending request is cancelled, so the wallet is whole again.
        $this->assertSame(100.0, (float) DB::table('mp_vendor_info')->where('customer_id', $vendor->id)->value('balance'));

        $this->patchJson('/api/v1/vendor-mcp/withdrawals/'.$id, ['description' => 'Too late'], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'withdrawal_not_pending');
    }

    public function test_another_vendors_withdrawal_is_not_readable(): void
    {
        [$vendorA] = $this->makeVendor([], 100);
        [$vendorB] = $this->makeVendor([], 100);

        $this->forgetAuthSession();

        $tokenB = $this->tokenFor($vendorB, ['vendor:read', 'vendor:write']);
        $created = $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 10], $this->authHeaders($tokenB))
            ->assertStatus(201);

        // A second call in one test would reuse the guard's cached user, so the
        // session guards are dropped before the next vendor's token is exercised.
        $this->forgetAuthSession();

        $tokenA = $this->tokenFor($vendorA, ['vendor:read', 'vendor:write']);

        $this->getJson('/api/v1/vendor-mcp/withdrawals/'.$created->json('data.id'), $this->authHeaders($tokenA))
            ->assertStatus(404)
            ->assertJsonPath('code', 'withdrawal_not_found');
    }

    public function test_a_read_only_token_cannot_cancel_an_order(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/cancel',
            ['confirm_cancel' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');

        $this->assertSame('pending', DB::table('ec_orders')->where('id', $order)->value('status'));
    }

    public function test_order_deletion_requires_explicit_confirmation(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->deleteJson('/api/v1/vendor-mcp/orders/'.$order, [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required')
            ->assertJsonPath('order_id', $order);

        $this->assertSame(1, DB::table('ec_orders')->where('id', $order)->count());
    }

    public function test_deleting_a_finished_order_removes_it_and_restocks_the_items(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $product = $this->makeProduct($store, ['quantity' => 5, 'with_storehouse_management' => true]);
        $order = $this->makeOrder($store, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        DB::table('ec_order_product')->insert([
            'order_id' => $order,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'qty' => 2,
            'price' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_order_addresses')->insert([
            'order_id' => $order,
            'type' => 'shipping_address',
            'name' => 'Rahim Uddin',
            'phone' => '01800000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_order_histories')->insert([
            'action' => 'create_order',
            'order_id' => $order,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_shipments')->insert([
            'order_id' => $order,
            'status' => 'delivered',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_order_metadata')->insert([
            'order_id' => $order,
            'meta_key' => 'locale',
            'meta_value' => 'en',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->deleteJson(
            '/api/v1/vendor-mcp/orders/'.$order,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.id', $order)
            ->assertJsonPath('data.deleted', true);

        // Order::deleted() removes the children and restocks; nothing is reimplemented here.
        $this->assertSame(0, DB::table('ec_orders')->where('id', $order)->count());
        $this->assertSame(0, DB::table('ec_order_product')->where('order_id', $order)->count());
        $this->assertSame(0, DB::table('ec_order_addresses')->where('order_id', $order)->count());
        $this->assertSame(0, DB::table('ec_order_histories')->where('order_id', $order)->count());
        $this->assertSame(0, DB::table('ec_shipments')->where('order_id', $order)->count());
        $this->assertSame(0, DB::table('ec_order_metadata')->where('order_id', $order)->count());
        $this->assertSame(7, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
    }

    public function test_an_unfinished_order_is_not_deletable(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->deleteJson(
            '/api/v1/vendor-mcp/orders/'.$order,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'order_not_finished')
            ->assertJsonPath('is_finished', false);

        $this->assertSame(1, DB::table('ec_orders')->where('id', $order)->count());
    }

    public function test_another_vendors_order_cannot_be_deleted(): void
    {
        [$vendorA, $storeA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();

        $orderB = $this->makeOrder($storeB, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendorA, ['vendor:write']);

        $this->deleteJson(
            '/api/v1/vendor-mcp/orders/'.$orderB,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');

        $this->assertSame(1, DB::table('ec_orders')->where('id', $orderB)->count());
    }

    public function test_deletion_is_refused_while_the_ecommerce_setting_is_off(): void
    {
        config(['plugins.ecommerce.general.prefix' => 'ecommerce_']);
        Setting::set('ecommerce_order_deletion_enabled', 0)->save();

        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->deleteJson(
            '/api/v1/vendor-mcp/orders/'.$order,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'order_deletion_disabled')
            ->assertJsonPath('setting', 'ecommerce_order_deletion_enabled');

        $this->assertSame(1, DB::table('ec_orders')->where('id', $order)->count());
    }

    public function test_deletion_is_refused_while_the_marketplace_setting_is_off(): void
    {
        Setting::set('marketplace_allow_vendor_delete_their_orders', 0)->save();

        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->deleteJson(
            '/api/v1/vendor-mcp/orders/'.$order,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'order_deletion_disabled')
            ->assertJsonPath('setting', 'marketplace_allow_vendor_delete_their_orders');

        $this->assertSame(1, DB::table('ec_orders')->where('id', $order)->count());
    }

    public function test_a_read_only_token_cannot_delete_an_order(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['status' => 'completed', 'is_finished' => true]);
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->deleteJson(
            '/api/v1/vendor-mcp/orders/'.$order,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');

        $this->assertSame(1, DB::table('ec_orders')->where('id', $order)->count());
    }

    public function test_order_notes_are_written_from_the_edit_form_fields(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/edit',
            ['description' => 'Customer asked for a gift wrap.', 'private_notes' => 'Checked by staff.'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.description', 'Customer asked for a gift wrap.')
            ->assertJsonPath('data.private_notes', 'Checked by staff.');

        $row = DB::table('ec_orders')->where('id', $order)->first();

        $this->assertSame('Customer asked for a gift wrap.', $row->description);
        $this->assertSame('Checked by staff.', $row->private_notes);
    }

    public function test_order_notes_update_only_the_supplied_field(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['description' => 'Old note']);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/edit',
            ['private_notes' => 'Staff only'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.description', 'Old note')
            ->assertJsonPath('data.private_notes', 'Staff only');
    }

    public function test_order_notes_can_be_cleared_with_an_explicit_null(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['description' => 'Old note', 'private_notes' => 'Keep me']);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/edit',
            ['description' => null],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.private_notes', 'Keep me');

        $this->assertNull(DB::table('ec_orders')->where('id', $order)->value('description'));
    }

    public function test_order_notes_refuse_an_empty_body(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson('/api/v1/vendor-mcp/orders/'.$order.'/edit', [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'nothing_to_update');
    }

    public function test_order_notes_refuse_an_order_of_another_store(): void
    {
        [$vendor] = $this->makeVendor();
        [$otherVendor, $otherStore] = $this->makeVendor();
        $foreign = $this->makeOrder($otherStore);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/orders/'.$foreign.'/edit',
            ['description' => 'Hijacked'],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');

        $this->assertNull(DB::table('ec_orders')->where('id', $foreign)->value('description'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeReturn(object $store, int $orderId, array $overrides = []): int
    {
        return DB::table('ec_order_returns')->insertGetId(array_merge([
            'code' => 'RET-'.uniqid(),
            'order_id' => $orderId,
            'store_id' => $store->getKey(),
            'user_id' => 0,
            'order_status' => 'completed',
            'return_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
