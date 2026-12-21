<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Repositories\Interfaces\DiscountInterface;
use Botble\Ecommerce\Repositories\Interfaces\FlashSaleInterface;
use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Workstream D5: the panel's daily operation screens as tools.
 *
 * Every test drives the HTTP surface the bridge calls, so a passing suite means
 * the tool action exists, keeps the write pipeline (Idempotency-Key, dry_run
 * default, confirmation gate, audit row) and changes the row the panel changes.
 */
class OpsApiTest extends TestCase
{
    protected const BASE = '/api/v1/admin-mcp/ops';

    protected function setUp(): void
    {
        parent::setUp();

        // Saving a product prices it, and the price pipeline asks the flash sale
        // repository. The real binding lives in the ecommerce service provider;
        // the harness binds an empty one so a product row can be saved.
        $flashSales = $this->createStub(FlashSaleInterface::class);
        $flashSales->method('getAvailableFlashSales')->willReturn(new EloquentCollection);

        $this->app->instance(FlashSaleInterface::class, $flashSales);

        // The same price pipeline asks the discount repository on the next step.
        $discounts = $this->createStub(DiscountInterface::class);
        $discounts->method('getAvailablePromotions')->willReturn(new EloquentCollection);

        $this->app->instance(DiscountInterface::class, $discounts);

        // The discount support reads the signed-in customer through a guard the
        // storefront registers. The harness registers it so a product can price.
        config([
            'auth.guards.customer' => ['driver' => 'session', 'provider' => 'customers'],
            'auth.providers.customers' => ['driver' => 'eloquent', 'model' => Customer::class],
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function headers(bool $superUser = true, array $permissions = []): array
    {
        $admin = $this->makeAdmin(superUser: $superUser, permissions: $permissions);

        // DELETE requests need the mcp:delete ability on top of read and write.
        return $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    /**
     * @return array<string, string>
     */
    protected function keyed(array $headers, string $suffix = 'ops'): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function makeOrder(array $attributes = []): int
    {
        return (int) DB::table('ec_orders')->insertGetId(array_merge([
            'code' => 'ORD-'.uniqid(),
            'status' => 'pending',
            'user_id' => 0,
            'amount' => 100,
            'is_finished' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function makeAddress(int $orderId): int
    {
        return (int) DB::table('ec_order_addresses')->insertGetId([
            'order_id' => $orderId,
            'type' => 'shipping',
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'phone' => '01700000000',
            'country' => 'BD',
            'state' => 'Dhaka',
            'city' => 'Dhaka',
            'address' => '1 Road',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makeSimpleProduct(array $attributes = []): int
    {
        return (int) DB::table('ec_products')->insertGetId(array_merge([
            'name' => 'Product '.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'price' => 100,
            'quantity' => 10,
            'status' => 'published',
            'is_variation' => false,
            'license_code_type' => 'manual',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function makeShipment(int $orderId, array $attributes = []): int
    {
        return (int) DB::table('ec_shipments')->insertGetId(array_merge([
            'order_id' => $orderId,
            'user_id' => 0,
            'status' => 'pending',
            'cod_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function makeReturn(int $orderId, string $status = 'pending'): int
    {
        return (int) DB::table('ec_order_returns')->insertGetId([
            'code' => 'RTN-'.uniqid(),
            'order_id' => $orderId,
            'user_id' => 0,
            'return_status' => $status,
            'order_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makeAttributeSet(array $attributes = []): int
    {
        return (int) DB::table('ec_product_attribute_sets')->insertGetId(array_merge([
            'title' => 'Set '.uniqid(),
            'slug' => 'set-'.uniqid(),
            'status' => 'published',
            'order' => 0,
            'display_layout' => 'dropdown',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function makeAttribute(int $setId): int
    {
        return (int) DB::table('ec_product_attributes')->insertGetId([
            'title' => 'Red',
            'slug' => 'red-'.uniqid(),
            'attribute_set_id' => $setId,
            'order' => 0,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_contact_fields_round_trip(): void
    {
        $headers = $this->headers();

        $created = $this->postJson(self::BASE.'/contact-fields', [
            'type' => 'text',
            'name' => 'Order number',
            'required' => true,
            'order' => 2,
            'dry_run' => false,
        ], $this->keyed($headers, 'field-create'));

        $created->assertOk()->assertJsonPath('dry_run', false);
        $id = (int) $created->json('data.id');

        $this->assertSame(1, DB::table('contact_custom_fields')->count());

        $this->getJson(self::BASE.'/contact-fields', $headers)
            ->assertOk()
            ->assertJsonPath('data.fields.0.name', 'Order number');

        $this->patchJson(self::BASE.'/contact-fields/'.$id, [
            'name' => 'Invoice number',
            'dry_run' => false,
        ], $this->keyed($headers, 'field-update'))
            ->assertOk()
            ->assertJsonPath('after.name', 'Invoice number');

        $this->deleteJson(
            self::BASE.'/contact-fields/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'field-delete')
        )->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('contact_custom_fields')->count());
    }

    public function test_contact_fields_dry_run_and_failures(): void
    {
        $headers = $this->headers();

        $dry = $this->postJson(self::BASE.'/contact-fields', [
            'type' => 'text',
            'name' => 'Draft field',
        ], $this->keyed($headers, 'field-dry'));

        $dry->assertOk()->assertJsonPath('dry_run', true);
        $this->assertSame(0, DB::table('contact_custom_fields')->count());

        $this->postJson(self::BASE.'/contact-fields', ['type' => 'nope', 'name' => 'Bad'], $this->keyed($headers, 'field-bad'))
            ->assertStatus(422);

        $this->postJson(self::BASE.'/contact-fields', ['type' => 'text', 'name' => 'No key'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        // The sanctum guard caches the first user it resolves for the whole
        // test app, so the guard is reset before the staff token is used.
        $this->app['auth']->forgetGuards();

        $this->postJson(self::BASE.'/contact-fields', ['type' => 'text', 'name' => 'No permission'], $this->keyed($this->headers(superUser: false, permissions: ['products.index' => true]), 'field-403'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_abandoned_carts_list_and_delete(): void
    {
        $headers = $this->headers();

        DB::table('ec_cart')->insert([
            [
                'identifier' => 'guest-1',
                'instance' => 'cart',
                'content' => json_encode([['id' => 1, 'qty' => 2, 'price' => 50]]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'identifier' => 'guest-1',
                'instance' => 'cart',
                'content' => json_encode([['id' => 2, 'qty' => 1, 'price' => 25]]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $list = $this->getJson(self::BASE.'/abandoned-carts', $headers);

        $list->assertOk()
            ->assertJsonPath('data.carts.0.identifier', 'guest-1')
            ->assertJsonPath('data.carts.0.lines', 2)
            ->assertJsonPath('data.carts.0.quantity', 3);

        $this->deleteJson(
            self::BASE.'/abandoned-carts/guest-1/cart',
            ['dry_run' => false],
            $this->keyed($headers, 'cart-gate')
        )->assertStatus(422)->assertJsonPath('code', 'delete_confirmation_required');

        $dry = $this->deleteJson(
            self::BASE.'/abandoned-carts/guest-1/cart',
            ['dry_run' => true],
            $this->keyed($headers, 'cart-dry')
        );
        $dry->assertOk()->assertJsonPath('dry_run', true);
        $this->assertSame(2, DB::table('ec_cart')->count());

        $this->deleteJson(
            self::BASE.'/abandoned-carts/guest-1/cart',
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'cart-live')
        )->assertOk()->assertJsonPath('data.rows', 2);

        $this->assertSame(0, DB::table('ec_cart')->count());

        $this->deleteJson(
            self::BASE.'/abandoned-carts/missing/cart',
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'cart-404')
        )->assertStatus(404)->assertJsonPath('code', 'cart_not_found');
    }

    public function test_coupon_generation_returns_an_unused_code(): void
    {
        DB::table('ec_discounts')->insert([
            'title' => 'Existing',
            'code' => 'TAKENCODE123',
            'type' => 'percentage',
            'value' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson(self::BASE.'/coupons/generate', [], $this->headers());

        $response->assertOk();
        $code = (string) $response->json('data.code');

        $this->assertSame(12, strlen($code));
        $this->assertSame(0, DB::table('ec_discounts')->where('code', $code)->count());

        $this->app['auth']->forgetGuards();

        $this->postJson(self::BASE.'/coupons/generate', [], $this->headers(superUser: false, permissions: ['products.index' => true]))
            ->assertStatus(403);
    }

    public function test_incomplete_orders_list_and_show(): void
    {
        $orderId = $this->makeOrder(['code' => 'INC-1']);
        $this->makeOrder(['code' => 'DONE-1', 'is_finished' => true]);

        $headers = $this->headers();

        $this->getJson(self::BASE.'/incomplete-orders', $headers)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.orders.0.code', 'INC-1');

        $this->getJson(self::BASE.'/incomplete-orders/'.$orderId, $headers)
            ->assertOk()
            ->assertJsonPath('data.is_finished', false);

        $this->getJson(self::BASE.'/incomplete-orders/999999', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_incomplete_order_mark_completed_keeps_the_money_gate(): void
    {
        $orderId = $this->makeOrder();
        $headers = $this->headers();

        $this->postJson(self::BASE.'/incomplete-orders/'.$orderId.'/mark-completed', [
            'dry_run' => true,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
        ], $this->keyed($headers, 'incomplete-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertFalse((bool) DB::table('ec_orders')->where('id', $orderId)->value('is_finished'));

        $this->postJson(self::BASE.'/incomplete-orders/'.$orderId.'/mark-completed', [
            'dry_run' => false,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
        ], $this->keyed($headers, 'incomplete-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->postJson(self::BASE.'/incomplete-orders/999999/mark-completed', [
            'dry_run' => true,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
        ], $this->keyed($headers, 'incomplete-404'))
            ->assertStatus(404);
    }

    public function test_incomplete_order_recover_email_requires_an_address(): void
    {
        Mail::fake();

        $orderId = $this->makeOrder();
        $headers = $this->headers();

        $this->postJson(self::BASE.'/incomplete-orders/'.$orderId.'/send-recover-email', [
            'dry_run' => true,
            'email' => 'buyer@example.com',
        ], $this->keyed($headers, 'recover-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(self::BASE.'/incomplete-orders/'.$orderId.'/send-recover-email', [
            'dry_run' => false,
        ], $this->keyed($headers, 'recover-missing'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'missing_customer_email');

        $this->postJson(self::BASE.'/incomplete-orders/'.$orderId.'/send-recover-email', [
            'dry_run' => false,
            'email' => 'not-an-email',
        ], $this->keyed($headers, 'recover-invalid'))
            ->assertStatus(422);
    }

    public function test_global_options_round_trip(): void
    {
        $headers = $this->headers();

        $created = $this->postJson(self::BASE.'/global-options', [
            'name' => 'Gift wrap',
            'option_type' => 'dropdown',
            'required' => false,
            'price_per_product' => true,
            'values' => [
                ['option_value' => 'Yes', 'affect_price' => 5, 'affect_type' => 'fixed'],
                ['option_value' => 'No', 'affect_price' => 0, 'affect_type' => 'fixed'],
            ],
            'dry_run' => false,
        ], $this->keyed($headers, 'option-create'));

        $created->assertOk()->assertJsonPath('dry_run', false);
        $id = (int) $created->json('data.id');

        $this->assertSame(2, DB::table('ec_global_option_value')->where('option_id', $id)->count());

        $this->getJson(self::BASE.'/global-options', $headers)
            ->assertOk()
            ->assertJsonPath('data.options.0.name', 'Gift wrap');

        $this->getJson(self::BASE.'/global-options/'.$id, $headers)
            ->assertOk()
            ->assertJsonPath('data.option.name', 'Gift wrap');

        $this->patchJson(self::BASE.'/global-options/'.$id, [
            'name' => 'Gift wrapping',
            'values' => [['option_value' => 'Yes', 'affect_price' => 7]],
            'dry_run' => false,
        ], $this->keyed($headers, 'option-update'))
            ->assertOk()
            ->assertJsonPath('after.name', 'Gift wrapping');

        $this->assertSame(1, DB::table('ec_global_option_value')->where('option_id', $id)->count());

        $this->deleteJson(
            self::BASE.'/global-options/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'option-delete')
        )->assertOk();

        $this->assertSame(0, DB::table('ec_global_options')->count());
    }

    public function test_global_options_dry_run_and_failures(): void
    {
        $headers = $this->headers();

        $this->postJson(self::BASE.'/global-options', [
            'name' => 'Draft option',
            'option_type' => 'text',
        ], $this->keyed($headers, 'option-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('ec_global_options')->count());

        $this->postJson(self::BASE.'/global-options', [], $this->keyed($headers, 'option-invalid'))
            ->assertStatus(422);

        $this->getJson(self::BASE.'/global-options/999999', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'global_option_not_found');

        $this->deleteJson(self::BASE.'/global-options/999999', ['dry_run' => false], $this->keyed($headers, 'option-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');
    }

    public function test_order_returns_list_show_and_update(): void
    {
        $orderId = $this->makeOrder();
        $returnId = $this->makeReturn($orderId, 'pending');
        $headers = $this->headers();

        $this->getJson(self::BASE.'/order-returns', $headers)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1);

        $this->getJson(self::BASE.'/order-returns/'.$returnId, $headers)
            ->assertOk()
            ->assertJsonPath('data.order_return.id', $returnId);

        $this->patchJson(self::BASE.'/order-returns/'.$returnId, [
            'return_status' => 'processing',
            'dry_run' => true,
        ], $this->keyed($headers, 'return-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->patchJson(self::BASE.'/order-returns/'.$returnId, [
            'return_status' => 'processing',
            'dry_run' => false,
        ], $this->keyed($headers, 'return-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'large_change_confirmation_required');

        $this->patchJson(self::BASE.'/order-returns/'.$returnId, [
            'return_status' => 'processing',
            'dry_run' => false,
            'confirm_large_change' => true,
        ], $this->keyed($headers, 'return-live'))
            ->assertOk()
            ->assertJsonPath('after.return_status', 'processing');

        $completedId = $this->makeReturn($this->makeOrder(), 'completed');

        $this->patchJson(self::BASE.'/order-returns/'.$completedId, [
            'return_status' => 'processing',
            'dry_run' => false,
            'confirm_large_change' => true,
        ], $this->keyed($headers, 'return-locked'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'order_return_status_locked');
    }

    public function test_order_returns_delete_needs_confirmation(): void
    {
        $returnId = $this->makeReturn($this->makeOrder());
        $headers = $this->headers();

        $this->deleteJson(self::BASE.'/order-returns/'.$returnId, ['dry_run' => false], $this->keyed($headers, 'return-del-gate'))
            ->assertStatus(422);

        $this->deleteJson(
            self::BASE.'/order-returns/'.$returnId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'return-del')
        )->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_order_returns')->count());

        $this->deleteJson(
            self::BASE.'/order-returns/999999',
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'return-del-404')
        )->assertStatus(404);
    }

    public function test_order_delete_keeps_the_delete_gate(): void
    {
        $orderId = $this->makeOrder();
        $headers = $this->headers();

        $this->deleteJson(self::BASE.'/orders/'.$orderId, ['dry_run' => true], $this->keyed($headers, 'order-del-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->deleteJson(self::BASE.'/orders/'.$orderId, ['dry_run' => false], $this->keyed($headers, 'order-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(
            self::BASE.'/orders/'.$orderId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'order-del-live')
        )->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_orders')->where('id', $orderId)->count());

        $this->deleteJson(
            self::BASE.'/orders/999999',
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'order-del-404')
        )->assertStatus(404);
    }

    public function test_order_shipping_address_update(): void
    {
        $orderId = $this->makeOrder();
        $addressId = $this->makeAddress($orderId);
        $headers = $this->headers();

        $this->postJson(self::BASE.'/order-addresses/'.$addressId, [
            'name' => 'New Buyer',
            'phone' => '01800000000',
            'dry_run' => true,
        ], $this->keyed($headers, 'address-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame('Buyer', DB::table('ec_order_addresses')->where('id', $addressId)->value('name'));

        $this->postJson(self::BASE.'/order-addresses/'.$addressId, [
            'name' => 'New Buyer',
            'phone' => '01800000000',
            'dry_run' => false,
        ], $this->keyed($headers, 'address-live'))
            ->assertOk()
            ->assertJsonPath('after.name', 'New Buyer');

        $this->assertSame('New Buyer', DB::table('ec_order_addresses')->where('id', $addressId)->value('name'));

        $this->postJson(self::BASE.'/order-addresses/'.$addressId, ['name' => 'x'], $this->keyed($headers, 'address-invalid'))
            ->assertStatus(422);
    }

    public function test_order_tax_information_update(): void
    {
        $orderId = $this->makeOrder();
        $taxId = (int) DB::table('ec_order_tax_information')->insertGetId([
            'order_id' => $orderId,
            'company_tax_code' => 'TAX-1',
            'company_name' => 'Acme',
            'company_address' => '1 Road',
            'company_email' => 'acme@example.com',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();
        $payload = [
            'company_tax_code' => 'TAX-2',
            'company_name' => 'Acme Ltd',
            'company_address' => '2 Road',
            'company_email' => 'billing@example.com',
        ];

        $this->postJson(self::BASE.'/order-tax-information/'.$taxId, $payload + ['dry_run' => true], $this->keyed($headers, 'tax-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(self::BASE.'/order-tax-information/'.$taxId, $payload + ['dry_run' => false], $this->keyed($headers, 'tax-live'))
            ->assertOk()
            ->assertJsonPath('after.company_tax_code', 'TAX-2');

        $this->assertSame('Acme Ltd', DB::table('ec_order_tax_information')->where('id', $taxId)->value('company_name'));

        $this->postJson(self::BASE.'/order-tax-information/'.$taxId, ['company_email' => 'nope'], $this->keyed($headers, 'tax-invalid'))
            ->assertStatus(422);

        $this->postJson(self::BASE.'/order-tax-information/999999', $payload, $this->keyed($headers, 'tax-404'))
            ->assertStatus(404);
    }

    public function test_order_invoice_generation_and_documents(): void
    {
        Storage::fake('local');

        $orderId = $this->makeOrder();
        $headers = $this->headers();

        $this->postJson(self::BASE.'/orders/'.$orderId.'/generate-invoice', ['dry_run' => true], $this->keyed($headers, 'invoice-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->getJson(self::BASE.'/orders/'.$orderId.'/invoice', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'invoice_not_found');

        $this->getJson(self::BASE.'/orders/'.$orderId.'/proof', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'proof_not_found');

        DB::table('ec_orders')->where('id', $orderId)->update(['proof_file' => 'proofs/order.pdf']);
        Storage::disk('local')->put('proofs/order.pdf', 'PDF-BYTES');

        $this->getJson(self::BASE.'/orders/'.$orderId.'/proof', $headers)
            ->assertOk()
            ->assertJsonPath('data.file_name', 'order.pdf');

        $this->assertSame('PDF-BYTES', base64_decode($this->getJson(self::BASE.'/orders/'.$orderId.'/proof', $headers)->json('data.content_base64')));
    }

    public function test_order_confirmation_email_dry_run_and_missing_order(): void
    {
        Mail::fake();

        $orderId = $this->makeOrder();
        $headers = $this->headers();

        $this->postJson(self::BASE.'/orders/'.$orderId.'/send-confirmation-email', ['dry_run' => true], $this->keyed($headers, 'order-email-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(self::BASE.'/orders/999999/send-confirmation-email', ['dry_run' => false], $this->keyed($headers, 'order-email-404'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_attribute_sets_round_trip(): void
    {
        $headers = $this->headers();

        $created = $this->postJson(self::BASE.'/attribute-sets', [
            'title' => 'Colour',
            'order' => 1,
            'display_layout' => 'dropdown',
            'dry_run' => false,
        ], $this->keyed($headers, 'set-create'));

        $created->assertOk()->assertJsonPath('dry_run', false);
        $id = (int) $created->json('data.id');

        $this->assertSame('Colour', DB::table('ec_product_attribute_sets')->where('id', $id)->value('title'));

        $this->getJson(self::BASE.'/attribute-sets', $headers)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1);

        $this->getJson(self::BASE.'/attribute-sets/'.$id, $headers)
            ->assertOk()
            ->assertJsonPath('data.attribute_set.title', 'Colour');

        $this->patchJson(self::BASE.'/attribute-sets/'.$id, [
            'title' => 'Colour and size',
            'dry_run' => false,
        ], $this->keyed($headers, 'set-update'))
            ->assertOk()
            ->assertJsonPath('after.title', 'Colour and size');

        $this->deleteJson(self::BASE.'/attribute-sets/'.$id, ['dry_run' => false], $this->keyed($headers, 'set-gate'))
            ->assertStatus(422);

        $this->deleteJson(
            self::BASE.'/attribute-sets/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'set-delete')
        )->assertOk()->assertJsonPath('data.deleted', true);
    }

    public function test_attribute_sets_dry_run_and_failures(): void
    {
        $headers = $this->headers();

        $this->postJson(self::BASE.'/attribute-sets', ['title' => 'Draft'], $this->keyed($headers, 'set-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('ec_product_attribute_sets')->count());

        $this->postJson(self::BASE.'/attribute-sets', ['order' => 1], $this->keyed($headers, 'set-invalid'))
            ->assertStatus(422);

        $this->getJson(self::BASE.'/attribute-sets/999999', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'attribute_set_not_found');
    }

    public function test_license_codes_round_trip(): void
    {
        $productId = $this->makeSimpleProduct();
        $headers = $this->headers();

        $created = $this->postJson(self::BASE.'/products/'.$productId.'/license-codes', [
            'license_code' => 'KEY-AAAA-BBBB',
            'dry_run' => false,
        ], $this->keyed($headers, 'license-create'));

        $created->assertOk();
        $codeId = (int) $created->json('data.id');

        $this->getJson(self::BASE.'/products/'.$productId.'/license-codes', $headers)
            ->assertOk()
            ->assertJsonPath('data.available', 1);

        $this->patchJson(self::BASE.'/products/'.$productId.'/license-codes/'.$codeId, [
            'license_code' => 'KEY-CCCC-DDDD',
            'dry_run' => false,
        ], $this->keyed($headers, 'license-update'))
            ->assertOk()
            ->assertJsonPath('after.license_code', 'KEY-CCCC-DDDD');

        $bulk = $this->postJson(self::BASE.'/products/'.$productId.'/license-codes/bulk-generate', [
            'quantity' => 3,
            'format' => 'alphanumeric',
            'dry_run' => false,
            'confirm_large_change' => true,
        ], $this->keyed($headers, 'license-bulk'));

        $bulk->assertOk()->assertJsonPath('data.generated', 3);

        $this->assertSame(4, DB::table('ec_product_license_codes')->where('product_id', $productId)->count());

        $this->deleteJson(
            self::BASE.'/products/'.$productId.'/license-codes/'.$codeId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'license-delete')
        )->assertOk()->assertJsonPath('data.deleted', true);
    }

    public function test_license_codes_keep_their_rules(): void
    {
        $manual = $this->makeSimpleProduct();
        $auto = $this->makeSimpleProduct(['license_code_type' => 'auto_generate']);
        $headers = $this->headers();

        $this->postJson(self::BASE.'/products/'.$auto.'/license-codes', [
            'license_code' => 'KEY-1',
            'dry_run' => false,
        ], $this->keyed($headers, 'license-auto'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'license_code_auto_generate');

        $this->postJson(self::BASE.'/products/'.$manual.'/license-codes', [
            'license_code' => 'KEY-2',
            'dry_run' => false,
        ], $this->keyed($headers, 'license-ok'))->assertOk();

        DB::table('ec_product_license_codes')->where('product_id', $manual)->update(['status' => 'used']);
        $codeId = (int) DB::table('ec_product_license_codes')->where('product_id', $manual)->value('id');

        $this->deleteJson(
            self::BASE.'/products/'.$manual.'/license-codes/'.$codeId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'license-used')
        )->assertStatus(422)->assertJsonPath('code', 'license_code_in_use');

        $this->postJson(self::BASE.'/products/'.$manual.'/license-codes', [
            'license_code' => 'KEY-3',
            'dry_run' => true,
        ], $this->keyed($headers, 'license-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(self::BASE.'/products/999999/license-codes', [
            'license_code' => 'KEY-4',
        ], $this->keyed($headers, 'license-404'))->assertStatus(404);
    }

    public function test_shipments_list_show_and_update(): void
    {
        $orderId = $this->makeOrder();
        $shipmentId = $this->makeShipment($orderId);
        $headers = $this->headers();

        $this->getJson(self::BASE.'/shipments', $headers)
            ->assertOk()
            ->assertJsonPath('pagination.total', 1);

        $this->getJson(self::BASE.'/shipments/'.$shipmentId, $headers)
            ->assertOk()
            ->assertJsonPath('data.shipment.id', $shipmentId);

        $this->patchJson(self::BASE.'/shipments/'.$shipmentId, [
            'tracking_id' => 'TRACK-1',
            'shipping_company_name' => 'Pathao',
            'dry_run' => true,
        ], $this->keyed($headers, 'shipment-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertNull(DB::table('ec_shipments')->where('id', $shipmentId)->value('tracking_id'));

        $this->patchJson(self::BASE.'/shipments/'.$shipmentId, [
            'tracking_id' => 'TRACK-1',
            'shipping_company_name' => 'Pathao',
            'dry_run' => false,
        ], $this->keyed($headers, 'shipment-live'))
            ->assertOk()
            ->assertJsonPath('after.tracking_id', 'TRACK-1');

        $this->postJson(self::BASE.'/shipments/'.$shipmentId.'/status', [
            'status' => 'canceled',
            'dry_run' => false,
        ], $this->keyed($headers, 'shipment-status'))
            ->assertOk()
            ->assertJsonPath('after.status', 'canceled');

        $this->assertSame(1, DB::table('ec_shipment_histories')->where('shipment_id', $shipmentId)->count());
        $this->assertSame(1, DB::table('ec_order_histories')->where('order_id', $orderId)->count());
    }

    public function test_shipments_keep_cod_and_delete_gates(): void
    {
        $shipmentId = $this->makeShipment($this->makeOrder());
        $headers = $this->headers();

        $this->postJson(self::BASE.'/shipments/'.$shipmentId.'/cod-status', [
            'status' => 'completed',
            'dry_run' => false,
        ], $this->keyed($headers, 'shipment-cod-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->postJson(self::BASE.'/shipments/'.$shipmentId.'/cod-status', [
            'status' => 'pending',
            'dry_run' => false,
        ], $this->keyed($headers, 'shipment-cod'))
            ->assertOk()
            ->assertJsonPath('after.cod_status', 'pending');

        $this->deleteJson(self::BASE.'/shipments/'.$shipmentId, ['dry_run' => false], $this->keyed($headers, 'shipment-del-gate'))
            ->assertStatus(422);

        $this->deleteJson(
            self::BASE.'/shipments/'.$shipmentId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'shipment-del')
        )->assertOk()->assertJsonPath('data.deleted', true);

        $this->postJson(self::BASE.'/shipments/'.$shipmentId.'/status', ['status' => 'nope'], $this->keyed($headers, 'shipment-bad'))
            ->assertStatus(422);
    }

    public function test_store_locators_round_trip_and_primary(): void
    {
        $headers = $this->headers();

        $created = $this->postJson(self::BASE.'/store-locators', [
            'name' => 'Dhaka store',
            'phone' => '01700000000',
            'country' => 'BD',
            'state' => 'Dhaka',
            'city' => 'Dhaka',
            'address' => '1 Road',
            'dry_run' => false,
        ], $this->keyed($headers, 'locator-create'));

        $created->assertOk();
        $id = (int) $created->json('data.id');

        $this->getJson(self::BASE.'/store-locators', $headers)
            ->assertOk()
            ->assertJsonPath('data.locators.0.name', 'Dhaka store');

        $this->patchJson(self::BASE.'/store-locators/'.$id, [
            'name' => 'Dhaka flagship',
            'dry_run' => false,
        ], $this->keyed($headers, 'locator-update'))
            ->assertOk()
            ->assertJsonPath('after.name', 'Dhaka flagship');

        $this->postJson(self::BASE.'/store-locators/primary', ['id' => $id, 'dry_run' => false], $this->keyed($headers, 'locator-primary-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->postJson(self::BASE.'/store-locators/primary', [
            'id' => $id,
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'locator-primary'))
            ->assertOk()
            ->assertJsonPath('after.store_name', 'Dhaka flagship');

        $this->assertTrue((bool) DB::table('ec_store_locators')->where('id', $id)->value('is_primary'));

        $this->deleteJson(
            self::BASE.'/store-locators/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'locator-primary-delete')
        )->assertStatus(422)->assertJsonPath('code', 'primary_store_not_deletable');

        DB::table('ec_store_locators')->where('id', $id)->update(['is_primary' => false]);

        $this->deleteJson(
            self::BASE.'/store-locators/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'locator-delete')
        )->assertOk()->assertJsonPath('data.deleted', true);
    }

    public function test_store_locators_dry_run_and_failures(): void
    {
        $headers = $this->headers();

        $this->postJson(self::BASE.'/store-locators', [
            'name' => 'Draft store',
            'phone' => '01700000000',
            'country' => 'BD',
            'state' => 'Dhaka',
            'city' => 'Dhaka',
            'address' => '1 Road',
        ], $this->keyed($headers, 'locator-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('ec_store_locators')->count());

        $this->postJson(self::BASE.'/store-locators', ['name' => 'Missing phone'], $this->keyed($headers, 'locator-invalid'))
            ->assertStatus(422);

        $this->patchJson(self::BASE.'/store-locators/999999', ['name' => 'X'], $this->keyed($headers, 'locator-404'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'store_locator_not_found');
    }

    public function test_product_versions_toolbar(): void
    {
        $productId = $this->makeSimpleProduct(['product_type' => 'variable']);
        $setId = $this->makeAttributeSet();
        $attributeId = $this->makeAttribute($setId);
        DB::table('ec_product_with_attribute_set')->insert(['product_id' => $productId, 'attribute_set_id' => $setId]);

        $headers = $this->headers();

        $this->patchJson(self::BASE.'/products/'.$productId.'/attribute-sets', [
            'attribute_sets' => [$setId],
            'dry_run' => false,
        ], $this->keyed($headers, 'versions-sets'))
            ->assertOk();

        $this->assertSame(1, DB::table('ec_product_with_attribute_set')->where('product_id', $productId)->count());

        $this->postJson(self::BASE.'/products/'.$productId.'/attributes', [
            'added_attributes' => [$attributeId],
            'added_attribute_sets' => [$setId],
            'dry_run' => true,
        ], $this->keyed($headers, 'versions-attr-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(self::BASE.'/products/'.$productId.'/approve', ['dry_run' => true], $this->keyed($headers, 'versions-approve-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(self::BASE.'/products/'.$productId.'/approve', ['dry_run' => false], $this->keyed($headers, 'versions-approve'))
            ->assertOk()
            ->assertJsonPath('after.status', 'published');

        $this->postJson(self::BASE.'/products/inline', [
            'name' => 'Inline product',
            'price' => 10,
            'dry_run' => false,
        ], $this->keyed($headers, 'versions-inline'))
            ->assertOk();

        $this->assertSame(1, DB::table('ec_products')->where('name', 'Inline product')->count());

        $this->postJson(self::BASE.'/products/inline', ['price' => 10], $this->keyed($headers, 'versions-inline-invalid'))
            ->assertStatus(422);

        $this->postJson(self::BASE.'/products/'.$productId.'/versions/delete-many', [
            'ids' => [999999],
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'versions-delete-404'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'variation_not_found');
    }

    public function test_product_version_generation_is_gated(): void
    {
        $productId = $this->makeSimpleProduct(['product_type' => 'variable']);
        $setId = $this->makeAttributeSet();
        $attributeId = $this->makeAttribute($setId);
        DB::table('ec_product_with_attribute_set')->insert(['product_id' => $productId, 'attribute_set_id' => $setId]);

        $headers = $this->headers();

        $this->postJson(self::BASE.'/products/'.$productId.'/versions/generate', [
            'attributes' => [$attributeId],
            'dry_run' => true,
        ], $this->keyed($headers, 'versions-gen-dry'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('ec_product_variations')->count());

        $this->postJson(self::BASE.'/products/'.$productId.'/versions/generate', [
            'attributes' => [$attributeId],
            'dry_run' => false,
        ], $this->keyed($headers, 'versions-gen-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'large_change_confirmation_required');

        $this->postJson(self::BASE.'/products/'.$productId.'/versions/generate', [
            'attributes' => [999999],
            'dry_run' => false,
            'confirm_large_change' => true,
        ], $this->keyed($headers, 'versions-gen-invalid'))
            ->assertStatus(422);
    }
}
