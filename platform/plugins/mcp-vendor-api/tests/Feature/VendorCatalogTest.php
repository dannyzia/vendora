<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

class VendorCatalogTest extends TestCase
{
    public function test_attributes_endpoint_lists_sets_with_their_values(): void
    {
        [$vendor] = $this->makeVendor();

        $setId = DB::table('ec_product_attribute_sets')->insertGetId([
            'title' => 'Size',
            'slug' => 'size',
            'status' => 'published',
            'order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_product_attributes')->insert([
            'title' => 'Large',
            'slug' => 'large',
            'attribute_set_id' => $setId,
            'order' => 1,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/attributes', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Size')
            ->assertJsonPath('data.0.attributes.0.title', 'Large')
            ->assertJsonPath('data.0.attributes.0.id', (int) DB::table('ec_product_attributes')->value('id'));
    }

    public function test_setting_tags_creates_missing_tags_and_replaces_the_list(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $product = $this->makeProduct($store);
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$product->id.'/tags',
            ['tags' => ['Eid', 'New Arrival']],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.tags', ['Eid', 'New Arrival']);

        $this->assertSame(2, DB::table('ec_product_tags')->count());
        $this->assertSame(2, DB::table('ec_product_tag_product')->where('product_id', $product->id)->count());

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$product->id.'/tags',
            ['tags' => ['Eid']],
            $this->authHeaders($token)
        )->assertOk();

        $this->assertSame(1, DB::table('ec_product_tag_product')->where('product_id', $product->id)->count());
    }

    public function test_relations_accept_only_products_of_the_same_store(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $product = $this->makeProduct($store);
        $related = $this->makeProduct($store, ['name' => 'Related']);
        $foreign = $this->makeProduct($otherStore, ['name' => 'Foreign']);

        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$product->id.'/relations',
            ['related_ids' => [$related->id], 'cross_sale_ids' => [$related->id]],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.related_ids', [$related->id])
            ->assertJsonPath('data.cross_sale_ids', [$related->id]);

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$product->id.'/relations',
            ['related_ids' => [$foreign->id]],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_relation_ids')
            ->assertJsonPath('invalid_ids', [$foreign->id]);

        $this->patchJson(
            '/api/v1/vendor-mcp/products/'.$product->id.'/relations',
            [],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'nothing_to_update');
    }

    public function test_a_coupon_can_be_created_listed_and_deleted_only_with_confirmation(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $id = $this->postJson('/api/v1/vendor-mcp/coupons', [
            'code' => 'EID25',
            'value' => 25,
            'type_option' => 'percentage',
            'quantity' => 100,
        ], $this->authHeaders($token))
            ->assertCreated()
            ->assertJsonPath('data.code', 'EID25')
            ->json('data.id');

        $this->getJson('/api/v1/vendor-mcp/coupons', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $this->deleteJson('/api/v1/vendor-mcp/coupons/'.$id, [], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('ec_discounts')->count());

        $this->deleteJson(
            '/api/v1/vendor-mcp/coupons/'.$id,
            ['confirm_delete' => true],
            $this->authHeaders($token)
        )->assertOk();

        $this->assertSame(0, DB::table('ec_discounts')->count());
    }

    public function test_a_percentage_coupon_cannot_exceed_one_hundred(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/coupons', [
            'code' => 'TOOBIG',
            'value' => 150,
            'type_option' => 'percentage',
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_coupon_value');

        $this->assertSame(0, DB::table('ec_discounts')->count());
    }

    public function test_a_coupon_code_is_generated_for_the_create_form_and_writes_nothing(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $first = $this->postJson('/api/v1/vendor-mcp/coupons/generate-code', [], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonStructure(['data'])
            ->json('data');

        $this->assertIsString($first);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{12}$/', $first);
        $this->assertSame(0, DB::table('ec_discounts')->count(), 'generating a code must not create a coupon');

        $second = $this->postJson('/api/v1/vendor-mcp/coupons/generate-code', [], $this->authHeaders($token))
            ->assertOk()
            ->json('data');

        $this->assertNotSame($first, $second, 'each call must produce a fresh code');
    }

    public function test_a_generated_coupon_code_never_repeats_an_existing_coupon_code(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/coupons', [
            'code' => 'TAKEN12CODE1',
            'value' => 10,
            'type_option' => 'amount',
        ], $this->authHeaders($token))->assertCreated();

        $code = $this->postJson('/api/v1/vendor-mcp/coupons/generate-code', [], $this->authHeaders($token))
            ->assertOk()
            ->json('data');

        $this->assertSame(0, DB::table('ec_discounts')->where('code', $code)->count());
        $this->assertSame(1, DB::table('ec_discounts')->count());
    }

    public function test_a_product_can_be_created_while_creating_an_order(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $response = $this->postJson('/api/v1/vendor-mcp/products/create-when-creating-order', [
            'name' => 'Order-time product',
            'price' => 75,
            'quantity' => 4,
            'description' => 'must be ignored',
        ], $this->authHeaders($token));

        $this->assertSame(201, $response->status(), $response->getContent());
        $response
            ->assertJsonPath('data.name', 'Order-time product')
            ->assertJsonPath('data.price', 75)
            ->assertJsonPath('data.quantity', 4)
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.store_id', $store->id);

        $id = (int) $response->json('data.id');
        $row = DB::table('ec_products')->where('id', $id)->first();

        $this->assertSame($store->id, (int) $row->store_id);
        $this->assertSame(0, (int) $row->is_variation);
        $this->assertSame('physical', $row->product_type);
        // Only the four panel fields are accepted; anything else is ignored.
        $this->assertNull($row->description);
        // The panel trait leaves no slug; this endpoint keeps the vendor API rule.
        $this->assertSame(1, DB::table('slugs')->where('reference_id', $id)->count());
    }

    public function test_the_order_time_product_cannot_be_placed_in_another_store(): void
    {
        [$vendor] = $this->makeVendor();
        [, $storeB] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $response = $this->postJson('/api/v1/vendor-mcp/products/create-when-creating-order', [
            'name' => 'Pinned product',
            'store_id' => $storeB->id,
        ], $this->authHeaders($token));

        $this->assertSame(201, $response->status(), $response->getContent());

        $id = (int) $response->json('data.id');

        $this->assertNotSame($storeB->id, (int) DB::table('ec_products')->where('id', $id)->value('store_id'));
    }

    public function test_the_order_time_product_needs_a_name_and_the_product_scope(): void
    {
        [$vendor] = $this->makeVendor();
        $writeToken = $this->tokenFor($vendor, ['vendor:write']);

        $missingName = $this->postJson('/api/v1/vendor-mcp/products/create-when-creating-order', [], $this->authHeaders($writeToken));

        $this->assertSame(422, $missingName->status(), $missingName->getContent());
        $missingName->assertJsonValidationErrors('name');

        // The guard caches the resolved token, so it is dropped before the second token.
        $this->forgetAuthSession();

        $readToken = $this->tokenFor($vendor, ['vendor:read']);

        $this->postJson('/api/v1/vendor-mcp/products/create-when-creating-order', ['name' => 'X'], $this->authHeaders($readToken))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');

        $this->assertSame(0, DB::table('ec_products')->count());
    }

    public function test_generating_a_coupon_code_requires_the_coupon_scope(): void
    {
        [$vendor] = $this->makeVendor();
        $readToken = $this->tokenFor($vendor, ['vendor:read']);

        $this->postJson('/api/v1/vendor-mcp/coupons/generate-code', [], $this->authHeaders($readToken))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');

        $this->postJson('/api/v1/vendor-mcp/coupons/generate-code', [])
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    public function test_reviews_are_limited_to_the_stores_products(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $own = $this->makeProduct($store);
        $foreign = $this->makeProduct($otherStore, ['name' => 'Foreign']);

        foreach ([[$own->id, 5, 'Great'], [$foreign->id, 1, 'Bad']] as [$productId, $star, $comment]) {
            DB::table('ec_reviews')->insert([
                'product_id' => $productId,
                'customer_name' => 'Shopper',
                'star' => $star,
                'comment' => $comment,
                'status' => 'published',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/reviews', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.comment', 'Great')
            ->assertJsonPath('data.data.0.star', 5)
            ->assertJsonMissingPath('data.data.0.customer_email');
    }

    public function test_messages_are_store_scoped(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();

        $mine = DB::table('mp_messages')->insertGetId([
            'store_id' => $store->getKey(),
            'name' => 'Shopper',
            'email' => 'shopper@example.com',
            'content' => 'Is this in stock?',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $foreign = DB::table('mp_messages')->insertGetId([
            'store_id' => $otherStore->getKey(),
            'name' => 'Other',
            'email' => 'other@example.com',
            'content' => 'Foreign message',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readToken = $this->tokenFor($vendor, ['vendor:read', 'vendor:write']);
        $writeToken = $readToken;

        $listResponse = $this->getJson('/api/v1/vendor-mcp/messages', $this->authHeaders($readToken));
        $this->assertSame(200, $listResponse->status(), $listResponse->getContent());

        $listResponse->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $mine);

        $this->getJson('/api/v1/vendor-mcp/messages/'.$foreign, $this->authHeaders($readToken))
            ->assertStatus(404)
            ->assertJsonPath('code', 'message_not_found');

        $deleteResponse = $this->deleteJson(
            '/api/v1/vendor-mcp/messages/'.$mine,
            ['confirm_delete' => true],
            $this->authHeaders($writeToken)
        );
        $this->assertSame(200, $deleteResponse->status(), $deleteResponse->getContent());

        $this->assertSame(1, DB::table('mp_messages')->count());
    }

    public function test_product_writes_accept_the_full_cost_and_media_fields(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $id = $this->postJson('/api/v1/vendor-mcp/products', [
            'name' => 'Costed product',
            'price' => 500,
            'cost_per_item' => 320.5,
            'video_media' => ['https://example.com/demo.mp4'],
            'price_includes_tax' => true,
            'minimum_order_quantity' => 2,
            'maximum_order_quantity' => 10,
            'barcode' => 'BAR-1',
        ], $this->authHeaders($token))
            ->assertCreated()
            ->assertJsonPath('data.cost_per_item', 320.5)
            ->assertJsonPath('data.price_includes_tax', true)
            ->assertJsonPath('data.video_media', ['https://example.com/demo.mp4'])
            ->assertJsonPath('data.minimum_order_quantity', 2)
            ->json('data.id');

        $this->getJson('/api/v1/vendor-mcp/products/'.$id, $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.cost_per_item', 320.5)
            ->assertJsonPath('data.barcode', 'BAR-1')
            ->assertJsonPath('data.tags', [])
            ->assertJsonPath('data.related_ids', []);
    }
}
