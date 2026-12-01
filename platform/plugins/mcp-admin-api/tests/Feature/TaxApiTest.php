<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class TaxApiTest extends TestCase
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

    protected function makeTax(array $overrides = []): int
    {
        return (int) DB::table('ec_taxes')->insertGetId(array_merge([
            'title' => 'VAT',
            'percentage' => 15,
            'priority' => 1,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function taxPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'VAT '.uniqid(),
            'percentage' => 15,
            'priority' => 1,
            'status' => 'published',
            'dry_run' => false,
        ], $overrides);
    }

    protected function makeRule(int $taxId, array $overrides = []): int
    {
        return (int) DB::table('ec_tax_rules')->insertGetId(array_merge([
            'tax_id' => $taxId,
            'country' => 'BD',
            'percentage' => 15,
            'priority' => 1,
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_the_tax_list_needs_its_permission_and_returns_the_rows(): void
    {
        $this->makeTax(['title' => 'Zero rated']);
        $this->makeTax();

        $noPermission = $this->makeAdmin(superUser: false);
        $readToken = $this->tokenFor($noPermission, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/taxes', $this->authHeaders($readToken))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'tax.index');

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/admin-mcp/taxes', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['id', 'title', 'percentage', 'priority', 'status', 'rules_count', 'is_default']]]);
    }

    public function test_a_tax_create_needs_permission_idempotency_and_is_dry_run_first(): void
    {
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/taxes', $this->taxPayload(), $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->postJson('/api/v1/admin-mcp/taxes', array_merge($this->taxPayload(), ['dry_run' => true]), $this->keyed($headers, 'tax-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.percentage', 15);

        $this->assertSame(0, DB::table('ec_taxes')->count());

        $noPermission = $this->makeAdmin(superUser: false);
        $this->app['auth']->forgetGuards();
        $token = $this->tokenFor($noPermission, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/taxes', $this->taxPayload(), $this->keyed($this->authHeaders($token), 'tax-perm'))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'tax.create');
    }

    public function test_a_live_tax_create_and_update(): void
    {
        $headers = $this->adminHeaders();

        $created = $this->postJson('/api/v1/admin-mcp/taxes', $this->taxPayload(['title' => 'AIT']), $this->keyed($headers, 'tax-live'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.title', 'AIT');

        $id = (int) $created->json('data.id');

        $this->patchJson('/api/v1/admin-mcp/taxes/'.$id, [
            'percentage' => 7.5,
            'dry_run' => false,
        ], $this->keyed($headers, 'tax-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.percentage', 7.5);

        $this->assertSame(7.5, (float) DB::table('ec_taxes')->where('id', $id)->value('percentage'));
    }

    public function test_a_tax_validation_failure_is_refused(): void
    {
        $this->postJson('/api/v1/admin-mcp/taxes', $this->taxPayload(['percentage' => 120]), $this->keyed($this->adminHeaders(), 'tax-invalid'))
            ->assertStatus(422)
            ->assertJsonPath('errors.percentage.0', 'The percentage must be between 0 and 99.99.');

        $this->assertSame(0, DB::table('ec_taxes')->count());
    }

    public function test_setting_the_default_tax_writes_the_setting(): void
    {
        $taxId = $this->makeTax(['title' => 'Default candidate']);
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/taxes/'.$taxId.'/default', ['dry_run' => true], $this->keyed($headers, 'tax-default-dry'))
            ->assertStatus(200)
            ->assertJsonPath('after.default_tax_id', $taxId);

        $this->assertNull(DB::table('settings')->where('key', 'ecommerce_default_tax_rate')->value('value'));

        $this->postJson('/api/v1/admin-mcp/taxes/'.$taxId.'/default', ['dry_run' => false], $this->keyed($headers, 'tax-default-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.default_tax_id', $taxId);

        $this->assertSame((string) $taxId, (string) DB::table('settings')->where('key', 'ecommerce_default_tax_rate')->value('value'));

        $this->getJson('/api/v1/admin-mcp/taxes', $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.0.id', $taxId);
    }

    public function test_deleting_a_tax_needs_confirmation_and_removes_its_rules(): void
    {
        $taxId = $this->makeTax();
        $this->makeRule($taxId);
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/taxes/'.$taxId, ['dry_run' => false], $this->keyed($headers, 'tax-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/taxes/'.$taxId, [], $this->keyed($headers, 'tax-del-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.rules_count', 1);

        $this->assertSame(1, DB::table('ec_taxes')->count());

        $this->deleteJson('/api/v1/admin-mcp/taxes/'.$taxId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'tax-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_taxes')->count());
        $this->assertSame(0, DB::table('ec_tax_rules')->count());
    }

    public function test_the_rule_list_needs_the_settings_permission(): void
    {
        $taxId = $this->makeTax();
        $this->makeRule($taxId);

        $this->getJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.country', 'BD')
            ->assertJsonPath('data.0.is_enabled', true);

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.settings.taxes');
    }

    public function test_a_rule_create_update_and_dry_run(): void
    {
        $taxId = $this->makeTax();
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules', [
            'country' => 'BD',
            'percentage' => 15,
            'dry_run' => true,
        ], $this->keyed($headers, 'rule-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('ec_tax_rules')->count());

        $created = $this->postJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules', [
            'country' => 'BD',
            'state' => 'Dhaka',
            'percentage' => 15,
            'dry_run' => false,
        ], $this->keyed($headers, 'rule-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.tax_id', $taxId)
            ->assertJsonPath('data.state', 'Dhaka');

        $ruleId = (int) $created->json('data.id');

        $this->patchJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules/'.$ruleId, [
            'percentage' => 5,
            'is_enabled' => false,
            'dry_run' => false,
        ], $this->keyed($headers, 'rule-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.percentage', 5)
            ->assertJsonPath('data.is_enabled', false);
    }

    public function test_a_rule_cannot_be_reached_through_another_tax(): void
    {
        $first = $this->makeTax(['title' => 'First']);
        $second = $this->makeTax(['title' => 'Second']);
        $ruleId = $this->makeRule($first);

        $this->patchJson('/api/v1/admin-mcp/taxes/'.$second.'/rules/'.$ruleId, [
            'percentage' => 9,
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'rule-foreign'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'tax_rule_not_found');
    }

    public function test_deleting_a_rule_needs_confirmation(): void
    {
        $taxId = $this->makeTax();
        $ruleId = $this->makeRule($taxId);
        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules/'.$ruleId, ['dry_run' => false], $this->keyed($headers, 'rule-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/taxes/'.$taxId.'/rules/'.$ruleId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'rule-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_tax_rules')->count());
    }
}
