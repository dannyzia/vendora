<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Ecommerce\Models\Shipment;
use Botble\Marketplace\Models\Store;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class VendorShipmentScreensTest extends TestCase
{
    public function test_the_shipment_list_only_shows_this_stores_shipments(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();

        $orderA = $this->makeOrder($store);
        $orderB = $this->makeOrder($store);
        $orderC = $this->makeOrder($otherStore);

        $shipmentA = $this->makeShipment($orderA, ['status' => 'picking', 'tracking_id' => 'TRACK-A']);
        $this->makeShipment($orderB, ['status' => 'delivered', 'tracking_id' => 'TRACK-B']);
        $this->makeShipment($orderC, ['status' => 'picking', 'tracking_id' => 'TRACK-C']);

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/shipments', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.meta.total', 2);

        $this->getJson('/api/v1/vendor-mcp/shipments?status=picking', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $shipmentA)
            ->assertJsonPath('data.data.0.tracking_id', 'TRACK-A');

        $this->getJson('/api/v1/vendor-mcp/shipments?search=TRACK-B', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.tracking_id', 'TRACK-B');

        $this->getJson('/api/v1/vendor-mcp/shipments?order_id='.$orderA, $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data');
    }

    public function test_a_shipment_of_another_store_is_never_returned(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();

        $own = $this->makeShipment($this->makeOrder($store));
        $foreign = $this->makeShipment($this->makeOrder($otherStore));

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/shipments/'.$own, $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.id', $own)
            ->assertJsonCount(0, 'data.histories');

        $this->getJson('/api/v1/vendor-mcp/shipments/'.$foreign, $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'shipment_not_found');
    }

    public function test_deleting_a_shipment_needs_the_confirmation_flag_and_hits_no_foreign_row(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();

        $shipment = $this->makeShipment($this->makeOrder($store));
        $foreign = $this->makeShipment($this->makeOrder($otherStore));

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->forgetAuthSession();

        $this->deleteJson('/api/v1/vendor-mcp/shipments/'.$shipment, [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/vendor-mcp/shipments/'.$foreign, ['confirm_delete' => true], $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'shipment_not_found');

        $this->deleteJson('/api/v1/vendor-mcp/shipments/'.$shipment, ['confirm_delete' => true], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_shipments')->where('id', $shipment)->count());
        $this->assertSame(1, DB::table('ec_shipments')->where('id', $foreign)->count());
    }

    public function test_a_return_request_of_another_store_cannot_be_deleted(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();

        $own = $this->makeReturn($store);
        $foreign = $this->makeReturn($otherStore);

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->forgetAuthSession();

        $this->deleteJson('/api/v1/vendor-mcp/returns/'.$own, [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/vendor-mcp/returns/'.$foreign, ['confirm_delete' => true], $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'return_not_found');

        $this->deleteJson('/api/v1/vendor-mcp/returns/'.$own, ['confirm_delete' => true], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_order_returns')->where('id', $own)->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeShipment(int $orderId, array $overrides = []): int
    {
        return Shipment::query()->create(array_merge([
            'order_id' => $orderId,
            'user_id' => 0,
            'status' => 'picking',
            'tracking_id' => 'TRACK-'.uniqid(),
        ], $overrides))->getKey();
    }

    protected function makeReturn(Store $store): int
    {
        return DB::table('ec_order_returns')->insertGetId([
            'code' => 'RET-'.uniqid(),
            'order_id' => $this->makeOrder($store),
            'store_id' => $store->getKey(),
            'user_id' => 0,
            'reason' => 'Damaged',
            'return_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
