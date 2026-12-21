<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The panel's delete-many modal: `POST vendor/tables/bulk-actions`.
 */
class VendorBulkActionTest extends TestCase
{
    public function test_bulk_delete_requires_explicit_confirmation(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $product = $this->makeProduct($store);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/tables/bulk-actions',
            ['table' => 'products', 'ids' => [(int) $product->getKey()]],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'bulk_action_confirmation_required')
            ->assertJsonPath('table', 'products');

        $this->assertSame(1, DB::table('ec_products')->where('id', $product->getKey())->count());
    }

    public function test_bulk_delete_deletes_only_the_stores_own_rows(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [$otherVendor, $otherStore] = $this->makeVendor();

        $first = $this->makeProduct($store);
        $second = $this->makeProduct($store);
        // ProductTable lists parent products only, so a variation row is skipped
        // even when it belongs to this store.
        $variation = $this->makeProduct($store, ['is_variation' => true]);
        $foreign = $this->makeProduct($otherStore);

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/tables/bulk-actions',
            [
                'table' => 'products',
                'ids' => [
                    (int) $first->getKey(),
                    (int) $second->getKey(),
                    (int) $variation->getKey(),
                    (int) $foreign->getKey(),
                ],
                'confirm_delete' => true,
            ],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.table', 'products')
            ->assertJsonPath('data.deleted', [(int) $first->getKey(), (int) $second->getKey()])
            ->assertJsonPath('data.skipped', [(int) $variation->getKey(), (int) $foreign->getKey()]);

        $this->assertSame(0, DB::table('ec_products')->where('id', $first->getKey())->count());
        $this->assertSame(0, DB::table('ec_products')->where('id', $second->getKey())->count());
        // The variation row and the other vendor's product are untouched.
        $this->assertSame(1, DB::table('ec_products')->where('id', $variation->getKey())->count());
        $this->assertSame(1, DB::table('ec_products')->where('id', $foreign->getKey())->count());
    }

    public function test_bulk_delete_answers_404_when_no_id_belongs_to_the_store(): void
    {
        [$vendor] = $this->makeVendor();
        [$otherVendor, $otherStore] = $this->makeVendor();
        $foreign = $this->makeProduct($otherStore);
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/tables/bulk-actions',
            ['table' => 'products', 'ids' => [(int) $foreign->getKey()], 'confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'bulk_action_none_found');

        $this->assertSame(1, DB::table('ec_products')->where('id', $foreign->getKey())->count());
    }

    public function test_bulk_delete_covers_coupons_and_messages(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $couponId = DB::table('ec_discounts')->insertGetId([
            'title' => 'Coupon',
            'code' => 'SAVE10',
            'store_id' => $store->getKey(),
            'value' => 10,
            'type' => 'percentage',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $messageId = DB::table('mp_messages')->insertGetId([
            'store_id' => $store->getKey(),
            'name' => 'Customer',
            'email' => 'customer@example.com',
            'content' => 'Hello',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson(
            '/api/v1/vendor-mcp/tables/bulk-actions',
            ['table' => 'coupons', 'ids' => [$couponId], 'confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', [$couponId]);

        $this->postJson(
            '/api/v1/vendor-mcp/tables/bulk-actions',
            ['table' => 'messages', 'ids' => [$messageId], 'confirm_delete' => true],
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', [$messageId]);

        $this->assertSame(0, DB::table('ec_discounts')->where('id', $couponId)->count());
        $this->assertSame(0, DB::table('mp_messages')->where('id', $messageId)->count());
    }

    public function test_bulk_delete_refuses_an_unknown_table(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->postJson(
            '/api/v1/vendor-mcp/tables/bulk-actions',
            ['table' => 'users', 'ids' => [1], 'confirm_delete' => true],
            $this->authHeaders($token)
        )->assertStatus(422);
    }
}
