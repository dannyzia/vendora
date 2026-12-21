<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Ecommerce\Models\Shipment;
use Botble\Marketplace\Models\Store;
use Botble\McpVendorApi\Tests\TestCase;
use Botble\Shippo\Shippo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VendorShippoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The shared schema is the ecommerce tables without the Shippo columns;
        // add exactly what the panel reads and writes on the order and shipment.
        Schema::table('ec_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('ec_orders', 'shipping_method')) {
                $table->string('shipping_method', 120)->nullable();
            }

            if (! Schema::hasColumn('ec_orders', 'shipping_option')) {
                $table->string('shipping_option', 120)->nullable();
            }
        });

        Schema::table('ec_shipments', function (Blueprint $table): void {
            foreach (['shipment_id', 'rate_id', 'label_url'] as $column) {
                if (! Schema::hasColumn('ec_shipments', $column)) {
                    $table->string($column)->nullable();
                }
            }

            if (! Schema::hasColumn('ec_shipments', 'metadata')) {
                $table->text('metadata')->nullable();
            }
        });
    }

    public function test_the_shippo_panel_needs_an_order_placed_with_shippo(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store, ['shipping_method' => 'cod']);
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders/'.$order.'/shippo', $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_a_shippo_order');
    }

    public function test_an_order_without_a_quoted_shipment_has_no_shippo_panel(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders/'.$order.'/shippo', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'shippo_shipment_not_found');
    }

    public function test_the_shippo_panel_never_reads_another_stores_shipment(): void
    {
        [$vendorA] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();
        $orderB = $this->makeShippoOrder($storeB);
        $this->makeShipment($orderB);

        $shippo = $this->fakeShippo($this->shipmentResponse());

        $token = $this->tokenFor($vendorA, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders/'.$orderB.'/shippo', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'order_not_found');

        $this->assertSame([], $shippo->calls);
    }

    public function test_the_shippo_panel_returns_the_selected_rate_and_the_parcel(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $this->makeShipment($order);

        $this->fakeShippo($this->shipmentResponse());

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders/'.$order.'/shippo', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.shippo_shipment_id', 'SHIPPO-1')
            ->assertJsonPath('data.rate.service_token', 'shippo_rate_a')
            ->assertJsonPath('data.rate.amount', 12.5)
            ->assertJsonPath('data.parcel.weight', 1.5)
            ->assertJsonPath('data.order.shipping_method', 'shippo')
            ->assertJsonPath('data.can_purchase_label', true)
            ->assertJsonPath('data.cod', null);
    }

    public function test_a_cash_on_delivery_amount_is_requoted_and_moved_to_the_order_rate(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $shipment = $this->makeShipment($order);

        // The order's payment relation is the payment_id column on the order.
        $paymentId = DB::table('payments')->insertGetId([
            'order_id' => $order,
            'amount' => 150,
            'currency' => 'BDT',
            'payment_channel' => 'cod',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_orders')->where('id', $order)->update(['payment_id' => $paymentId]);

        $this->fakeShippo(
            $this->shipmentResponse([
                'extra' => ['COD' => ['amount' => 100, 'currency' => 'BDT']],
            ]),
            $this->shipmentResponse([
                'object_id' => 'SHIPPO-2',
                'extra' => ['COD' => ['amount' => 150, 'currency' => 'BDT']],
                'rates' => [
                    $this->rate('shippo_rate_a', 12.5, 'RATE-A'),
                    $this->rate('shippo_rate_b', 8.0, 'RATE-B'),
                ],
            ])
        );

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders/'.$order.'/shippo', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.shippo_shipment_id', 'SHIPPO-2')
            ->assertJsonPath('data.rate.service_token', 'shippo_rate_a')
            ->assertJsonPath('data.cod.amount', 150)
            ->assertJsonPath('data.cod.order_amount', 150);

        $this->assertSame('RATE-A', DB::table('ec_shipments')->where('id', $shipment->id)->value('rate_id'));
        $this->assertSame('SHIPPO-2', DB::table('ec_shipments')->where('id', $shipment->id)->value('shipment_id'));
    }

    public function test_rate_shopping_lists_the_other_rates_cheapest_first(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $this->makeShipment($order);

        $this->fakeShippo(
            $this->shipmentResponse(),
            $this->shipmentResponse([
                'object_id' => 'SHIPPO-2',
                'rates' => [
                    $this->rate('shippo_rate_a', 12.5, 'RATE-A'),
                    $this->rate('shippo_rate_c', 5.0, 'RATE-C'),
                    $this->rate('shippo_rate_b', 8.0, 'RATE-B'),
                ],
            ])
        );

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders/'.$order.'/shippo/rates', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.selected.service_token', 'shippo_rate_a')
            ->assertJsonCount(2, 'data.rates')
            ->assertJsonPath('data.rates.0.service_token', 'shippo_rate_c')
            ->assertJsonPath('data.rates.1.service_token', 'shippo_rate_b');
    }

    public function test_buying_a_label_is_refused_without_explicit_confirmation(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $this->makeShipment($order);

        $shippo = $this->fakeShippo($this->shipmentResponse());

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->forgetAuthSession();

        $this->postJson('/api/v1/vendor-mcp/orders/'.$order.'/shippo/transaction', [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'purchase_not_confirmed');

        $this->postJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/shippo/transaction',
            ['confirm_purchase' => 'no'],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'purchase_not_confirmed');

        $this->assertSame([], $shippo->calls);
    }

    public function test_buying_a_label_records_the_transaction_and_two_histories(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $shipment = $this->makeShipment($order);

        $this->fakeShippo($this->shipmentResponse(), [], [
            'status' => 'SUCCESS',
            'object_id' => 'TRANSACTION-1',
            'tracking_number' => 'TRACK-123',
            'tracking_url_provider' => 'https://track.example.com/TRACK-123',
            'label_url' => 'https://labels.example.com/TRACK-123.pdf',
        ]);

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->forgetAuthSession();

        $this->postJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/shippo/transaction',
            ['confirm_purchase' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.label_url', 'https://labels.example.com/TRACK-123.pdf')
            ->assertJsonPath('data.shipment.status', 'ready_to_be_shipped_out')
            ->assertJsonPath('data.shipment.rate_id', 'RATE-shippo_rate_a');

        $row = DB::table('ec_shipments')->where('id', $shipment->id)->first();

        // The panel stores the Shippo transaction id, not the tracking number.
        $this->assertSame('TRANSACTION-1', $row->tracking_id);
        $this->assertSame('ready_to_be_shipped_out', $row->status);
        $this->assertSame(2, DB::table('ec_shipment_histories')->where('order_id', $order)->count());
    }

    public function test_switching_to_another_rate_moves_the_order_and_the_shipment(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeShippoOrder($store);
        $shipment = $this->makeShipment($order);

        $this->fakeShippo(
            $this->shipmentResponse(),
            $this->shipmentResponse([
                'object_id' => 'SHIPPO-2',
                'rates' => [
                    $this->rate('shippo_rate_a', 12.5, 'RATE-A'),
                    $this->rate('shippo_rate_b', 8.0, 'RATE-B'),
                ],
            ])
        );

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->forgetAuthSession();

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/shippo/rate',
            ['shipping_option' => 'shippo_rate_b'],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.order.shipping_option', 'shippo_rate_b')
            ->assertJsonPath('data.shipment.rate_id', 'RATE-B');

        $this->assertSame(
            'shippo_rate_b',
            DB::table('ec_orders')->where('id', $order)->value('shipping_option')
        );
        $this->assertSame('SHIPPO-2', DB::table('ec_shipments')->where('id', $shipment->id)->value('shipment_id'));
        $this->assertSame(1, DB::table('ec_shipment_histories')->where('order_id', $order)->count());

        $this->patchJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/shippo/rate',
            ['shipping_option' => 'not_a_rate'],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'rate_not_found');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeShippoOrder(Store $store, array $overrides = []): int
    {
        return $this->makeOrder($store, array_merge([
            'shipping_method' => 'shippo',
            'shipping_option' => 'shippo_rate_a',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeShipment(int $orderId, array $overrides = []): Shipment
    {
        return Shipment::query()->create(array_merge([
            'order_id' => $orderId,
            'user_id' => 0,
            'status' => 'picking',
            'shipment_id' => 'SHIPPO-1',
            'rate_id' => 'RATE-shippo_rate_a',
        ], $overrides));
    }

    /**
     * Bind a fake of the plugin's own service, skipping its constructor: that one
     * reads the plugin settings and opens its log channel, neither of which exists
     * here, and every method this controller calls is overridden below.
     *
     * @param  array<string, mixed>  $shipment
     * @param  array<string, mixed>  $requoted
     * @param  array<string, mixed>  $transaction
     */
    protected function fakeShippo(array $shipment, array $requoted = [], array $transaction = []): object
    {
        $fake = new class extends Shippo
        {
            /** @var array<string, mixed> */
            public array $shipment = [];

            /** @var array<string, mixed> */
            public array $requoted = [];

            /** @var array<string, mixed> */
            public array $transaction = [];

            /** @var array<int, array{0: string, 1: string}> */
            public array $calls = [];

            public function __construct() {}

            public function retrieveShipment(string $shipmentId): array
            {
                $this->calls[] = ['retrieve', $shipmentId];

                return $this->shipment;
            }

            /**
             * @param  array<string, mixed>  $params
             * @return array<string, mixed>
             */
            public function createShipment(array $params): array
            {
                $this->calls[] = ['create', (string) ($params['address_to'] ?? '')];

                return $this->requoted;
            }

            /**
             * @param  array<int, array<string, mixed>>  $rates
             * @return array<int, array<string, mixed>>
             */
            public function sortRates(array $rates): array
            {
                usort($rates, static fn (array $left, array $right): int => $left['amount_local'] <=> $right['amount_local']);

                return $rates;
            }

            /**
             * @return array<string, mixed>
             */
            public function createTransaction(string $rateId): array
            {
                $this->calls[] = ['transaction', $rateId];

                return $this->transaction;
            }
        };

        $fake->shipment = $shipment;
        $fake->requoted = $requoted === [] ? $shipment : $requoted;
        $fake->transaction = $transaction;

        $this->app->instance(Shippo::class, $fake);

        return $fake;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function shipmentResponse(array $overrides = []): array
    {
        return array_merge([
            'object_id' => 'SHIPPO-1',
            'status' => 'SUCCESS',
            'address_from' => ['object_id' => 'ADDR-FROM', 'object_state' => 'VALID'],
            'address_to' => ['object_id' => 'ADDR-TO', 'object_state' => 'VALID'],
            'parcels' => [[
                'object_id' => 'PARCEL-1',
                'weight' => 1.5,
                'mass_unit' => 'kg',
                'length' => 10,
                'width' => 8,
                'height' => 5,
                'distance_unit' => 'cm',
            ]],
            'rates' => [
                $this->rate('shippo_rate_a', 12.5, 'RATE-shippo_rate_a'),
                $this->rate('shippo_rate_b', 8.0, 'RATE-shippo_rate_b'),
            ],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rate(string $serviceToken, float $amount, string $id): array
    {
        return [
            'object_id' => $id,
            'amount_local' => $amount,
            'currency_local' => 'BDT',
            'provider' => 'Shippo',
            'servicelevel' => ['token' => $serviceToken, 'name' => strtoupper($serviceToken)],
            'estimated_days' => 3,
            'provider_image_75' => 'https://example.com/'.$serviceToken.'.png',
        ];
    }
}
