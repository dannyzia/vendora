<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Testing\TestResponse;

// Both plugins intentionally ship without a composer.json, so their test
// namespaces are not in Composer's autoload map. Load the support classes
// explicitly (the vendor schema reuses the admin ecommerce schema).
require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The connector endpoint: a remote MCP client gets one URL and speaks JSON-RPC
 * to it. Every tool call must land on the same middleware and controller as the
 * equivalent REST call.
 */
class VendorMcpProtocolTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function rpc(array $payload, ?string $token = null): TestResponse
    {
        $headers = $token === null
            ? ['Accept' => 'application/json, text/event-stream']
            : $this->authHeaders($token);

        return $this->postJson('/api/v1/vendor-mcp', $payload, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    protected function toolCall(string $tool, array $arguments = [], mixed $id = 1): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ];
    }

    public function test_initialize_returns_the_negotiated_protocol_version_and_tool_capability(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-03-26',
                'capabilities' => (object) [],
                'clientInfo' => ['name' => 'probe', 'version' => '0'],
            ],
        ], $this->tokenFor($vendor, $this->allAbilities()))
            ->assertStatus(200)
            ->assertJsonPath('jsonrpc', '2.0')
            ->assertJsonPath('id', 1)
            ->assertJsonPath('result.protocolVersion', '2025-03-26')
            ->assertJsonPath('result.capabilities.tools.listChanged', false)
            ->assertJsonPath('result.serverInfo.name', 'vendora-vendor-mcp');
    }

    public function test_initialize_falls_back_to_the_latest_version_for_an_unknown_one(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc([
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '1999-01-01'],
        ], $this->tokenFor($vendor, ['vendor:read']))
            ->assertStatus(200)
            ->assertJsonPath('result.protocolVersion', '2025-06-18');
    }

    public function test_tools_list_only_offers_tools_the_token_can_call(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $names = array_column((array) $response->json('result.tools'), 'name');

        $this->assertContains('vendor_health', $names);
        $this->assertContains('vendor_get_store', $names);
        $this->assertContains('vendor_list_products', $names);
        // vendor:read is the base read ability, so read tools of every scope are offered.
        $this->assertContains('vendor_list_orders', $names);
        $this->assertContains('vendor_list_withdrawals', $names);
        // Write tools need vendor:write or their own scope.
        $this->assertNotContains('vendor_update_store', $names);
        $this->assertNotContains('vendor_create_product', $names);
        $this->assertNotContains('vendor_request_withdrawal', $names);
    }

    public function test_tools_list_follows_scoped_abilities(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'],
            $this->tokenFor($vendor, ['vendor:payouts'])
        )->assertStatus(200);

        $names = array_column((array) $response->json('result.tools'), 'name');

        $this->assertContains('vendor_list_withdrawals', $names);
        $this->assertContains('vendor_request_withdrawal', $names);
        $this->assertContains('vendor_health', $names);
        // A payout scope must not widen into another scope's tools.
        $this->assertNotContains('vendor_get_store', $names);
        $this->assertNotContains('vendor_list_orders', $names);
        $this->assertNotContains('vendor_update_store', $names);
    }

    public function test_tools_list_is_empty_for_a_wildcard_token(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/list'],
            $this->tokenFor($vendor, ['*'])
        )
            ->assertStatus(200)
            ->assertJsonPath('result.tools', []);
    }

    public function test_a_tool_call_reaches_the_api_with_the_callers_token(): void
    {
        [$vendor, $store] = $this->makeVendor();

        $response = $this->rpc($this->toolCall('vendor_health'), $this->tokenFor($vendor, ['vendor:read']))
            ->assertStatus(200)
            ->assertJsonPath('result.content.0.type', 'text');

        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertIsArray($payload);
        $this->assertSame($store->getKey(), $payload['data']['store']['id']);
        $this->assertSame($vendor->getKey(), $payload['data']['vendor']['id']);
        $this->assertArrayNotHasKey('isError', (array) $response->json('result'));

        // The health payload must echo the token that made the call, not a
        // session token: a connector has no way to check its own scopes otherwise.
        $this->assertSame(['vendor:read'], $payload['data']['token']['abilities']);
        $this->assertTrue($payload['data']['capabilities']['read']);
        $this->assertFalse($payload['data']['capabilities']['write']);
        $this->assertFalse($payload['data']['capabilities']['payouts']);
    }

    public function test_a_tool_outside_the_token_scope_is_refused_before_the_api_runs(): void
    {
        [$vendor, $store] = $this->makeVendor();

        $response = $this->rpc(
            $this->toolCall('vendor_update_store', ['name' => 'Renamed by MCP']),
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $this->assertTrue((bool) $response->json('result.isError'));

        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertSame('missing_token_ability', $payload['code']);
        $this->assertSame($store->name, $store->refresh()->name);
    }

    public function test_an_update_with_no_fields_is_refused_with_nothing_to_update(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            $this->toolCall('vendor_update_store', []),
            $this->tokenFor($vendor, ['vendor:write'])
        )->assertStatus(200);

        $this->assertTrue((bool) $response->json('result.isError'));

        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertSame('nothing_to_update', $payload['code']);
    }

    public function test_a_write_tool_persists_through_the_api(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $product = $this->makeProduct($store);

        $response = $this->rpc(
            $this->toolCall('vendor_update_inventory', [
                'id' => $product->getKey(),
                'quantity' => 42,
                'stock_status' => 'in_stock',
            ]),
            $this->tokenFor($vendor, ['vendor:read', 'vendor:inventory'])
        )->assertStatus(200);

        $this->assertArrayNotHasKey('isError', (array) $response->json('result'));
        $this->assertSame(42, (int) $product->refresh()->quantity);
    }

    public function test_a_product_from_another_store_answers_404_as_a_tool_error(): void
    {
        [$vendor] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $foreign = $this->makeProduct($otherStore);

        $response = $this->rpc(
            $this->toolCall('vendor_get_product', ['id' => $foreign->getKey()]),
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $this->assertTrue((bool) $response->json('result.isError'));

        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertSame('product_not_found', $payload['code']);
    }

    public function test_an_unknown_method_answers_method_not_found(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 9, 'method' => 'resources/list'],
            $this->tokenFor($vendor, ['vendor:read'])
        )
            ->assertStatus(200)
            ->assertJsonPath('error.code', -32601);
    }

    public function test_a_notification_is_acknowledged_without_a_body(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(202);
    }

    public function test_no_token_is_refused(): void
    {
        $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(401);
    }

    public function test_a_customer_token_is_refused(): void
    {
        $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
            $this->tokenFor($this->makeCustomer(), ['vendor:read'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_token_required');
    }
}
