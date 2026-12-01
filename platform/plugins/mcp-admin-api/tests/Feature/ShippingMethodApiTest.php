<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class ShippingMethodApiTest extends TestCase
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
            'name' => 'Delivery',
            'type' => 'based_on_price',
            'from' => 0,
            'to' => null,
            'price' => 100,
            'shipping_id' => $regionId,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_the_method_list_needs_the_shipping_permission(): void
    {
        $region = $this->makeRegion();
        $this->makeRule($region, ['price' => 80]);

        $this->getJson('/api/v1/admin-mcp/shipping/methods', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.0.title', 'Bangladesh')
            ->assertJsonPath('data.0.country', 'BD')
            ->assertJsonPath('data.0.rules.0.price', 80)
            ->assertJsonStructure(['data' => [['id', 'title', 'country', 'rules' => [['id', 'name', 'type', 'from', 'to', 'price']]]]]);

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/shipping/methods', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.settings.shipping');
    }

    public function test_creating_a_region_also_creates_its_default_rule_from_the_catch_all_region(): void
    {
        $catchAll = $this->makeRegion(null, 'All');
        $this->makeRule($catchAll, ['price' => 60, 'from' => 0, 'to' => 500]);

        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/shipping/regions', ['country' => 'BD', 'dry_run' => true], $this->keyed($headers, 'region-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.rule.price', 60)
            ->assertJsonPath('after.rule.type', 'based_on_price');

        $this->assertSame(1, DB::table('ec_shipping')->count());

        $created = $this->postJson('/api/v1/admin-mcp/shipping/regions', ['country' => 'BD', 'dry_run' => false], $this->keyed($headers, 'region-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.country', 'BD')
            ->assertJsonPath('data.rules.0.price', 60);

        $this->assertSame(2, DB::table('ec_shipping')->count());
        $this->assertSame(1, DB::table('ec_shipping_rules')->where('shipping_id', $created->json('data.id'))->count());
    }

    public function test_a_region_create_needs_an_idempotency_key(): void
    {
        $this->postJson('/api/v1/admin-mcp/shipping/regions', ['country' => 'BD'], $this->adminHeaders())
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, DB::table('ec_shipping')->count());
    }

    public function test_a_rule_create_checks_the_region_type_compatibility(): void
    {
        $catchAll = $this->makeRegion(null, 'All');
        $headers = $this->adminHeaders();

        // The panel builds its type list from availableLabels(), which drops the
        // location and zip types while the location plugin is inactive or zip codes are
        // off. The API validates against the same list, so the type is refused as
        // invalid rather than created in a state the panel would never produce.
        $this->postJson('/api/v1/admin-mcp/shipping/rules', [
            'shipping_id' => $catchAll,
            'name' => 'By district',
            'type' => 'based_on_location',
            'from' => 0,
            'price' => 50,
            'dry_run' => false,
        ], $this->keyed($headers, 'rule-location-bad'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('type');

        $this->assertSame(0, DB::table('ec_shipping_rules')->count());

        $this->postJson('/api/v1/admin-mcp/shipping/rules', [
            'shipping_id' => $catchAll,
            'name' => 'By price',
            'type' => 'based_on_price',
            'from' => 0,
            'to' => 1000,
            'price' => 50,
            'dry_run' => false,
        ], $this->keyed($headers, 'rule-price-ok'))
            ->assertStatus(200)
            ->assertJsonPath('data.type', 'based_on_price')
            ->assertJsonPath('data.shipping_id', $catchAll);
    }

    public function test_a_rule_update_and_dry_run(): void
    {
        $region = $this->makeRegion();
        $ruleId = $this->makeRule($region, ['price' => 100]);
        $headers = $this->adminHeaders();

        $this->patchJson('/api/v1/admin-mcp/shipping/rules/'.$ruleId, ['price' => 120, 'dry_run' => true], $this->keyed($headers, 'rule-upd-dry'))
            ->assertStatus(200)
            ->assertJsonPath('after.price', 120);

        $this->assertSame(100.0, (float) DB::table('ec_shipping_rules')->where('id', $ruleId)->value('price'));

        $this->patchJson('/api/v1/admin-mcp/shipping/rules/'.$ruleId, ['price' => 120, 'dry_run' => false], $this->keyed($headers, 'rule-upd-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.price', 120);

        $this->assertSame(120.0, (float) DB::table('ec_shipping_rules')->where('id', $ruleId)->value('price'));
    }

    public function test_deleting_the_last_rule_deletes_the_region(): void
    {
        $region = $this->makeRegion();
        $ruleId = $this->makeRule($region);
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/shipping/rules/'.$ruleId, ['dry_run' => false], $this->keyed($headers, 'rule-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/shipping/rules/'.$ruleId, [], $this->keyed($headers, 'rule-del-dry'))
            ->assertStatus(200)
            ->assertJsonPath('after.region_deleted', true);

        $this->assertSame(1, DB::table('ec_shipping_rules')->count());

        $this->deleteJson('/api/v1/admin-mcp/shipping/rules/'.$ruleId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'rule-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.region_deleted', true);

        $this->assertSame(0, DB::table('ec_shipping_rules')->count());
        $this->assertSame(0, DB::table('ec_shipping')->count());
    }

    public function test_deleting_one_of_two_rules_keeps_the_region(): void
    {
        $region = $this->makeRegion();
        $first = $this->makeRule($region);
        $this->makeRule($region, ['name' => 'Second']);

        $this->deleteJson('/api/v1/admin-mcp/shipping/rules/'.$first, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($this->adminHeaders(), 'rule-del-one'))
            ->assertStatus(200)
            ->assertJsonPath('data.remaining_rules', 1)
            ->assertJsonPath('data.region_deleted', false);

        $this->assertSame(1, DB::table('ec_shipping')->count());
    }

    public function test_deleting_a_region_takes_its_rules(): void
    {
        $region = $this->makeRegion();
        $this->makeRule($region);
        $this->makeRule($region, ['name' => 'Second']);
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/shipping/regions/'.$region, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'region-del'))
            ->assertStatus(200)
            ->assertJsonPath('before.rules_count', 2)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_shipping')->count());
        $this->assertSame(0, DB::table('ec_shipping_rules')->count());
    }
}
