<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Botble\Setting\Facades\Setting;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class CurrencyApiTest extends TestCase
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

    protected function makeCurrency(string $title = 'USD', array $overrides = []): int
    {
        return (int) DB::table('ec_currencies')->insertGetId(array_merge([
            'title' => $title,
            'symbol' => '$',
            'is_prefix_symbol' => 1,
            'order' => 0,
            'decimals' => 2,
            'exchange_rate' => 1,
            'is_default' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_the_currency_list_masks_the_api_key_and_needs_the_permission(): void
    {
        $this->makeCurrency('BDT', ['is_default' => 1, 'symbol' => 'Tk']);
        $this->makeCurrency('USD', ['exchange_rate' => 0.0091]);

        Setting::set('ecommerce_api_layer_api_key', 'live-key-123')->save();
        Setting::set('ecommerce_thousands_separator', '.')->save();

        $response = $this->getJson('/api/v1/admin-mcp/currencies', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.0.title', 'BDT')
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.1.exchange_rate', 0.0091)
            ->assertJsonPath('settings.thousands_separator', '.')
            ->assertJsonPath('settings.api_layer_api_key', '********')
            ->assertJsonStructure([
                'data' => [['id', 'title', 'symbol', 'is_prefix_symbol', 'order', 'decimals', 'number_format_style', 'space_between_price_and_currency', 'is_default', 'exchange_rate']],
                'meta' => ['total'],
                'settings',
                'currency_codes',
            ]);

        $this->assertStringNotContainsString('live-key-123', $response->getContent());

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/currencies', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.settings.currencies');
    }

    public function test_a_dry_run_shows_the_changes_without_writing(): void
    {
        $id = $this->makeCurrency('USD', ['exchange_rate' => 1]);

        $this->patchJson('/api/v1/admin-mcp/currencies', [
            'currencies' => [
                ['id' => $id, 'title' => 'USD', 'symbol' => 'US$', 'decimals' => 2, 'exchange_rate' => 0.5],
            ],
            'thousands_separator' => ',',
            'dry_run' => true,
        ], $this->keyed($this->adminHeaders(), 'currency-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.currencies.0.symbol', 'US$')
            ->assertJsonPath('after.currencies.0.exchange_rate', 0.5);

        $this->assertSame(1.0, (float) DB::table('ec_currencies')->where('id', $id)->value('exchange_rate'));
        $this->assertSame('$', DB::table('ec_currencies')->where('id', $id)->value('symbol'));
    }

    public function test_a_live_save_updates_creates_deletes_and_stores_the_settings(): void
    {
        $usd = $this->makeCurrency('USD', ['exchange_rate' => 1]);
        $bdt = $this->makeCurrency('BDT', ['symbol' => 'Tk']);

        $this->patchJson('/api/v1/admin-mcp/currencies', [
            'currencies' => [
                ['id' => $usd, 'title' => 'USD', 'symbol' => 'US$', 'decimals' => 2, 'exchange_rate' => 110],
                ['title' => 'EUR', 'symbol' => 'EUR', 'decimals' => 2, 'exchange_rate' => 118],
            ],
            'deleted_currency_ids' => [$bdt],
            'thousands_separator' => '.',
            'decimal_separator' => ',',
            'add_space_between_price_and_currency' => true,
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($this->adminHeaders(), 'currency-live'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.0.symbol', 'US$')
            ->assertJsonCount(2, 'data');

        $this->assertSame('US$', DB::table('ec_currencies')->where('id', $usd)->value('symbol'));
        $this->assertSame(0, DB::table('ec_currencies')->where('id', $bdt)->count());
        $this->assertSame(1, DB::table('ec_currencies')->where('title', 'EUR')->count());
        $this->assertSame('.', setting('ecommerce_thousands_separator'));
        $this->assertSame(',', setting('ecommerce_decimal_separator'));
        $this->assertSame('1', setting('ecommerce_add_space_between_price_and_currency'));
    }

    public function test_a_save_needs_an_idempotency_key_and_the_system_confirmation(): void
    {
        $id = $this->makeCurrency('USD');

        $payload = [
            'currencies' => [['id' => $id, 'title' => 'USD', 'symbol' => '$', 'decimals' => 2]],
        ];

        $this->patchJson('/api/v1/admin-mcp/currencies', $payload, $this->adminHeaders())
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->patchJson('/api/v1/admin-mcp/currencies', array_merge($payload, ['dry_run' => false]), $this->keyed($this->adminHeaders(), 'currency-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');
    }

    public function test_a_currency_cannot_be_updated_and_deleted_in_the_same_call(): void
    {
        $id = $this->makeCurrency('USD');

        $this->patchJson('/api/v1/admin-mcp/currencies', [
            'currencies' => [['id' => $id, 'title' => 'USD', 'symbol' => '$']],
            'deleted_currency_ids' => [$id],
            'dry_run' => true,
        ], $this->keyed($this->adminHeaders(), 'currency-conflict'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'currency_delete_conflict');
    }

    public function test_a_masked_api_key_sent_back_is_ignored(): void
    {
        $id = $this->makeCurrency('USD');
        Setting::set('ecommerce_api_layer_api_key', 'real-key')->save();

        $this->patchJson('/api/v1/admin-mcp/currencies', [
            'currencies' => [['id' => $id, 'title' => 'USD', 'symbol' => '$']],
            'api_layer_api_key' => '********',
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($this->adminHeaders(), 'currency-mask'))
            ->assertStatus(200)
            ->assertJsonPath('skipped_masked_secrets.0', 'api_layer_api_key');

        $this->assertSame('real-key', setting('ecommerce_api_layer_api_key'));
    }

    public function test_refreshing_rates_is_refused_until_the_provider_is_configured(): void
    {
        $this->postJson('/api/v1/admin-mcp/currencies/refresh-rates', [], $this->keyed($this->adminHeaders(), 'rates-off'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'exchange_rate_api_not_configured');
    }

    public function test_refreshing_rates_previews_without_calling_the_provider(): void
    {
        $this->makeCurrency('USD');

        Setting::set('ecommerce_use_exchange_rate_from_api', '1')->save();
        Setting::set('ecommerce_exchange_rate_api_provider', 'api_layer')->save();
        Setting::set('ecommerce_api_layer_api_key', 'key')->save();

        $this->postJson('/api/v1/admin-mcp/currencies/refresh-rates', ['dry_run' => true], $this->keyed($this->adminHeaders(), 'rates-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.provider', 'api_layer');

        $this->postJson('/api/v1/admin-mcp/currencies/refresh-rates', ['dry_run' => false], $this->keyed($this->adminHeaders(), 'rates-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');
    }
}
