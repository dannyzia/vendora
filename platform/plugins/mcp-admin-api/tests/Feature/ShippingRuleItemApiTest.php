<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class ShippingRuleItemApiTest extends TestCase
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

    protected function makeRegion(?string $country = 'BD', string $title = 'Bangladesh'): int
    {
        return (int) DB::table('ec_shipping')->insertGetId([
            'title' => $title,
            'country' => $country,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makeRule(int $regionId, array $overrides = []): int
    {
        return (int) DB::table('ec_shipping_rules')->insertGetId(array_merge([
            'name' => 'Inside Dhaka',
            'type' => 'based_on_zipcode',
            'from' => 0,
            'to' => null,
            'price' => 100,
            'shipping_id' => $regionId,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeItem(int $ruleId, array $overrides = []): int
    {
        return (int) DB::table('ec_shipping_rule_items')->insertGetId(array_merge([
            'shipping_rule_id' => $ruleId,
            'name' => null,
            'country' => 'BD',
            'state' => null,
            'city' => null,
            'zip_code' => null,
            'zip_code_from' => '1200',
            'zip_code_to' => '1299',
            'adjustment_price' => 10,
            'is_enabled' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_items_are_listed_per_rule_and_need_the_shipping_permission(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region);
        $other = $this->makeRule($region, ['name' => 'Outside', 'price' => 50]);

        $this->makeItem($rule, ['zip_code_from' => '1000', 'zip_code_to' => '2000', 'adjustment_price' => 10]);
        $this->makeItem($rule, ['zip_code_from' => '3000', 'adjustment_price' => 5, 'is_enabled' => 0]);
        $this->makeItem($other, ['zip_code_from' => '9000']);

        $this->getJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('shipping_rule.id', $rule)
            ->assertJsonPath('shipping_rule.type', 'based_on_zipcode')
            ->assertJsonPath('shipping_rule.country', 'BD')
            ->assertJsonStructure([
                'data' => [[
                    'id',
                    'shipping_rule_id',
                    'name',
                    'country',
                    'state',
                    'city',
                    'zip_code',
                    'zip_code_from',
                    'zip_code_to',
                    'adjustment_price',
                    'is_enabled',
                ]],
            ]);

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.settings.shipping');
    }

    public function test_listing_an_unknown_rule_is_a_404(): void
    {
        $this->getJson('/api/v1/admin-mcp/shipping/rules/999/items', $this->adminHeaders())
            ->assertStatus(404)
            ->assertJsonPath('code', 'shipping_rule_not_found');
    }

    public function test_create_previews_then_writes_and_forces_the_region_country(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region);
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', [
            'zip_code_from' => '4000',
            'zip_code_to' => '4999',
            'adjustment_price' => 15,
            'country' => 'US',
            'dry_run' => true,
        ], $this->keyed($headers, 'item-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.country', 'BD')
            ->assertJsonPath('after.shipping_rule_id', $rule)
            ->assertJsonPath('after.adjustment_price', 15);

        $this->assertSame(0, DB::table('ec_shipping_rule_items')->count());

        $created = $this->postJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', [
            'zip_code_from' => '4000',
            'zip_code_to' => '4999',
            'adjustment_price' => 15,
            'country' => 'US',
            'dry_run' => false,
        ], $this->keyed($headers, 'item-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.country', 'BD')
            ->assertJsonPath('data.zip_code_from', '4000')
            ->assertJsonPath('data.is_enabled', true);

        $this->assertSame(1, DB::table('ec_shipping_rule_items')->count());
        $this->assertSame(
            'BD',
            DB::table('ec_shipping_rule_items')->where('id', $created->json('data.id'))->value('country')
        );
    }

    public function test_create_needs_an_idempotency_key(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region);

        $this->postJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', [
            'zip_code_from' => '4000',
        ], $this->adminHeaders())
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, DB::table('ec_shipping_rule_items')->count());
    }

    public function test_create_refuses_a_rule_type_that_has_no_items(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region, ['type' => 'based_on_price']);

        $this->postJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', [
            'adjustment_price' => 5,
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'item-wrong-type'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'shipping_rule_items_not_supported');

        $this->assertSame(0, DB::table('ec_shipping_rule_items')->count());
    }

    public function test_a_zip_rule_item_requires_a_lower_zip_bound(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region);

        $this->postJson('/api/v1/admin-mcp/shipping/rules/'.$rule.'/items', [
            'zip_code_to' => '4999',
            'adjustment_price' => 5,
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'item-no-zip'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('zip_code_from');
    }

    public function test_update_previews_then_writes_and_keeps_the_region_country(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region);
        $item = $this->makeItem($rule, ['adjustment_price' => 10]);
        $headers = $this->adminHeaders();

        $this->patchJson('/api/v1/admin-mcp/shipping/rule-items/'.$item, [
            'adjustment_price' => 25,
            'dry_run' => true,
        ], $this->keyed($headers, 'item-upd-dry'))
            ->assertStatus(200)
            ->assertJsonPath('after.adjustment_price', 25);

        $this->assertSame(10.0, (float) DB::table('ec_shipping_rule_items')->where('id', $item)->value('adjustment_price'));

        $this->patchJson('/api/v1/admin-mcp/shipping/rule-items/'.$item, [
            'adjustment_price' => 25,
            'dry_run' => false,
        ], $this->keyed($headers, 'item-upd-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.adjustment_price', 25)
            ->assertJsonPath('data.country', 'BD');

        $this->assertSame(25.0, (float) DB::table('ec_shipping_rule_items')->where('id', $item)->value('adjustment_price'));
    }

    public function test_updating_an_unknown_item_is_a_404(): void
    {
        $this->patchJson('/api/v1/admin-mcp/shipping/rule-items/999', [
            'adjustment_price' => 25,
        ], $this->keyed($this->adminHeaders(), 'item-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'shipping_rule_item_not_found');
    }

    public function test_delete_is_gated_then_removes_the_item(): void
    {
        $region = $this->makeRegion();
        $rule = $this->makeRule($region);
        $item = $this->makeItem($rule);
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/shipping/rule-items/'.$item, [
            'dry_run' => false,
        ], $this->keyed($headers, 'item-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('ec_shipping_rule_items')->count());

        $this->deleteJson('/api/v1/admin-mcp/shipping/rule-items/'.$item, [], $this->keyed($headers, 'item-del-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.id', $item);

        $this->assertSame(1, DB::table('ec_shipping_rule_items')->count());

        $this->deleteJson('/api/v1/admin-mcp/shipping/rule-items/'.$item, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'item-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_shipping_rule_items')->count());
        $this->assertSame(1, DB::table('ec_shipping_rules')->count());
    }
}
