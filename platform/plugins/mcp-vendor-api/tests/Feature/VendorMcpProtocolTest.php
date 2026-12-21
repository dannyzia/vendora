<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Mcp\ToolCatalog;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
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
    protected function rpc(array $payload, ?string $token = null, string $uri = '/api/v1/vendor-mcp'): TestResponse
    {
        $headers = $token === null
            ? ['Accept' => 'application/json, text/event-stream']
            : $this->authHeaders($token);

        return $this->postJson($uri, $payload, $headers);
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

    public function test_an_order_tool_is_dispatched_through_the_api_with_its_confirmation_guard(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $order = $this->makeOrder($store);

        $response = $this->rpc(
            $this->toolCall('vendor_cancel_order', ['id' => $order]),
            $this->tokenFor($vendor, ['vendor:write'])
        )->assertStatus(200);

        $this->assertTrue((bool) $response->json('result.isError'));

        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertSame('cancel_confirmation_required', $payload['code']);
        $this->assertSame('pending', DB::table('ec_orders')->where('id', $order)->value('status'));
    }

    public function test_a_specification_tool_is_dispatched_through_the_api(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $created = $this->rpc(
            $this->toolCall('vendor_create_specification_group', [
                'name' => 'Display',
                'description' => 'Screen details',
            ]),
            $token
        )->assertStatus(200);

        $payload = json_decode((string) $created->json('result.content.0.text'), true);

        $this->assertEmpty($created->json('result.isError'));
        $this->assertSame('Display', $payload['data']['name']);

        $groupId = (int) $payload['data']['id'];

        $this->assertSame(
            (int) $vendor->getKey(),
            (int) DB::table('ec_specification_groups')->where('id', $groupId)->value('author_id')
        );

        // The nested options payload survives the arm, and the API rule still applies.
        $rejected = $this->rpc(
            $this->toolCall('vendor_create_specification_attribute', [
                'group_id' => $groupId,
                'name' => 'Panel',
                'type' => 'select',
            ]),
            $token
        )->assertStatus(200);

        $rejectedPayload = json_decode((string) $rejected->json('result.content.0.text'), true);

        $this->assertTrue((bool) $rejected->json('result.isError'));
        $this->assertSame('options_required', $rejectedPayload['code']);
    }

    public function test_the_catalogue_exposes_the_order_lifecycle_tools(): void
    {
        $catalog = app(ToolCatalog::class);
        $names = array_column($catalog->all(), 'name');

        $expected = [
            'vendor_confirm_order',
            'vendor_cancel_order',
            'vendor_update_order_address',
            'vendor_resend_order_email',
            'vendor_update_cod_status',
            'vendor_list_returns',
            'vendor_get_return',
            'vendor_update_return',
            'vendor_get_withdrawal',
            'vendor_update_withdrawal',
        ];

        foreach ($expected as $tool) {
            $this->assertContains($tool, $names);
        }

        $this->assertCount(87, $names);
        $this->assertSame(['vendor:write', 'vendor:orders'], $catalog->abilitiesFor('vendor_cancel_order'));
        $this->assertSame(['vendor:read', 'vendor:orders'], $catalog->abilitiesFor('vendor_list_returns'));
        $this->assertSame(['vendor:write', 'vendor:payouts'], $catalog->abilitiesFor('vendor_update_withdrawal'));
    }

    public function test_an_unknown_method_answers_method_not_found(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 9, 'method' => 'sampling/createMessage'],
            $this->tokenFor($vendor, ['vendor:read'])
        )
            ->assertStatus(200)
            ->assertJsonPath('error.code', -32601);
    }

    public function test_initialize_advertises_resources_and_prompts(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 10, 'method' => 'initialize', 'params' => []],
            $this->tokenFor($vendor, ['vendor:read'])
        )
            ->assertStatus(200)
            ->assertJsonPath('result.capabilities.resources.listChanged', false)
            ->assertJsonPath('result.capabilities.resources.subscribe', false)
            ->assertJsonPath('result.capabilities.prompts.listChanged', false);
    }

    public function test_resources_list_needs_no_ability_beyond_the_token_itself(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 11, 'method' => 'resources/list'],
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $uris = array_column((array) $response->json('result.resources'), 'uri');

        $this->assertSame([
            'vendora://vendor/catalog',
            'vendora://vendor/scopes',
            'vendora://vendor/guide',
        ], $uris);
    }

    public function test_resources_read_returns_the_whole_tool_catalogue_as_json(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            [
                'jsonrpc' => '2.0',
                'id' => 12,
                'method' => 'resources/read',
                'params' => ['uri' => 'vendora://vendor/catalog'],
            ],
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $this->assertSame('vendora://vendor/catalog', $response->json('result.contents.0.uri'));
        $this->assertSame('application/json', $response->json('result.contents.0.mimeType'));

        $payload = json_decode((string) $response->json('result.contents.0.text'), true);

        $this->assertIsArray($payload);
        $this->assertSame(87, $payload['tool_count']);
        $this->assertSame(
            ['vendor:write', 'vendor:orders'],
            $payload['tools']['vendor_cancel_order']['required_abilities']
        );
        $this->assertArrayHasKey('input_schema', $payload['tools']['vendor_update_inventory']);
    }

    public function test_resources_read_rejects_an_unknown_uri(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            [
                'jsonrpc' => '2.0',
                'id' => 13,
                'method' => 'resources/read',
                'params' => ['uri' => 'vendora://vendor/does-not-exist'],
            ],
            $this->tokenFor($vendor, ['vendor:read'])
        )
            ->assertStatus(200)
            ->assertJsonPath('error.code', -32602);
    }

    public function test_prompts_list_returns_the_task_recipes(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            ['jsonrpc' => '2.0', 'id' => 14, 'method' => 'prompts/list'],
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $names = array_column((array) $response->json('result.prompts'), 'name');

        $this->assertSame(['fulfil_open_orders', 'restock_low_stock', 'audit_product_catalog'], $names);
        $this->assertSame('status', $response->json('result.prompts.0.arguments.0.name'));
    }

    public function test_prompts_get_fills_in_its_arguments_and_clamps_them(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->rpc(
            [
                'jsonrpc' => '2.0',
                'id' => 15,
                'method' => 'prompts/get',
                'params' => [
                    'name' => 'fulfil_open_orders',
                    'arguments' => ['status' => 'pending', 'limit' => 9999],
                ],
            ],
            $this->tokenFor($vendor, ['vendor:read'])
        )->assertStatus(200);

        $text = (string) $response->json('result.messages.0.content.text');

        $this->assertSame('user', $response->json('result.messages.0.role'));
        $this->assertStringContainsString('status: "pending"', $text);
        // A limit above the maximum is clamped instead of reaching the API.
        $this->assertStringContainsString('per_page: 50', $text);
    }

    public function test_prompts_get_rejects_an_unknown_prompt(): void
    {
        [$vendor] = $this->makeVendor();

        $this->rpc(
            [
                'jsonrpc' => '2.0',
                'id' => 16,
                'method' => 'prompts/get',
                'params' => ['name' => 'delete_everything'],
            ],
            $this->tokenFor($vendor, ['vendor:read'])
        )
            ->assertStatus(200)
            ->assertJsonPath('error.code', -32602);
    }

    public function test_product_pagination_links_use_the_public_https_origin(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->makeProduct($store);
        $this->makeProduct($store);

        $response = $this->rpc(
            $this->toolCall('vendor_list_products', ['per_page' => 1, 'page' => 1]),
            $this->tokenFor($vendor, ['vendor:read']),
            'https://shop.example.test/api/v1/vendor-mcp'
        )->assertStatus(200);

        $this->assertArrayNotHasKey('isError', (array) $response->json('result'));

        $payload = json_decode((string) $response->json('result.content.0.text'), true);

        $this->assertIsArray($payload);
        $this->assertCount(1, $payload['data']);
        $this->assertSame(1, (int) $payload['meta']['current_page']);
        $this->assertSame(2, (int) $payload['meta']['last_page']);
        $this->assertSame(1, (int) $payload['meta']['per_page']);

        $next = (string) $payload['links']['next'];
        $this->assertStringStartsWith('https://shop.example.test/api/v1/vendor-mcp/products?', $next);
        $this->assertStringContainsString('per_page=1', $next);
        $this->assertStringContainsString('page=2', $next);
        $this->assertStringNotContainsString('localhost', $next);

        $first = (string) $payload['links']['first'];
        $this->assertStringStartsWith('https://shop.example.test/api/v1/vendor-mcp/products?', $first);
        $this->assertStringNotContainsString('localhost', $first);

        // The second page still resolves through the same route with its parameters.
        $second = $this->rpc(
            $this->toolCall('vendor_list_products', ['per_page' => 1, 'page' => 2]),
            $this->tokenFor($vendor, ['vendor:read']),
            'https://shop.example.test/api/v1/vendor-mcp'
        )->assertStatus(200);

        $secondPayload = json_decode((string) $second->json('result.content.0.text'), true);
        $this->assertCount(1, $secondPayload['data']);
        $this->assertSame(2, (int) $secondPayload['meta']['current_page']);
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
