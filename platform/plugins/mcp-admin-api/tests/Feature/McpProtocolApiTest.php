<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The MCP endpoint the three web connectors POST to.
 */
class McpProtocolApiTest extends TestCase
{
    protected const ENDPOINT = '/api/v1/admin-mcp/mcp';

    public function test_an_anonymous_probe_gets_the_oauth_challenge(): void
    {
        $this->postJson(self::ENDPOINT, $this->initialize())
            ->assertStatus(401)
            ->assertJsonPath('code', 'access_token_required')
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource/api/v1/admin-mcp').'"');
    }

    public function test_initialize_negotiates_the_protocol_version(): void
    {
        $token = $this->tokenFor($this->makeAdmin(superUser: true));

        $this->rpc($token, $this->initialize())
            ->assertStatus(200)
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'vendora-admin-mcp')
            ->assertJsonPath('result.capabilities.tools.listChanged', false);
    }

    public function test_tools_list_exposes_describe_and_request(): void
    {
        $token = $this->tokenFor($this->makeAdmin(superUser: true));

        $response = $this->rpc($token, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertStatus(200);

        $names = array_column($response->json('result.tools'), 'name');

        $this->assertSame(['admin_describe', 'admin_request'], $names);

        $request = $response->json('result.tools.1.inputSchema');

        $this->assertSame(['method', 'path'], $request['required']);
        $this->assertSame(['GET', 'POST', 'PATCH', 'DELETE'], $request['properties']['method']['enum']);
    }

    public function test_admin_describe_lists_the_registered_endpoints(): void
    {
        $token = $this->tokenFor($this->makeAdmin(superUser: true));

        $payload = $this->callTool($token, 'admin_describe', ['group' => 'products'], 3);

        $uris = array_column($payload['endpoints'] ?? [], 'uri');

        $this->assertContains('api/v1/admin-mcp/products', $uris);
        $this->assertContains('api/v1/admin-mcp/products/{id}', $uris);
        $this->assertNotContains('api/v1/admin-mcp/orders', $uris);
    }

    public function test_admin_request_reads_through_the_real_route(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $payload = $this->callTool($token, 'admin_request', [
            'method' => 'GET',
            'path' => 'api/v1/admin-mcp/health',
        ], 4);

        $this->assertSame(200, $payload['status']);
        $this->assertTrue($payload['ok']);
        $this->assertSame('mcp-admin-api.health', $payload['route']);
    }

    public function test_admin_request_refuses_a_path_outside_the_admin_surface(): void
    {
        $token = $this->tokenFor($this->makeAdmin(superUser: true), ['mcp:read']);

        $payload = $this->callTool($token, 'admin_request', [
            'method' => 'GET',
            'path' => 'api/v1/vendor-mcp/products',
        ], 5);

        $this->assertSame('endpoint_out_of_scope', $payload['code']);
    }

    public function test_read_only_token_cannot_write_through_the_tool(): void
    {
        $product = $this->makeProduct(['quantity' => 4]);
        $token = $this->tokenFor($this->makeAdmin(superUser: true), ['mcp:read']);

        $payload = $this->callTool($token, 'admin_request', [
            'method' => 'PATCH',
            'path' => 'api/v1/admin-mcp/products/'.$product->id.'/inventory',
            'body' => ['quantity' => 50, 'dry_run' => false],
        ], 6);

        $this->assertSame(403, $payload['status']);
        $this->assertSame('missing_token_ability', $payload['data']['code']);
    }

    public function test_write_defaults_to_dry_run_and_changes_nothing(): void
    {
        $product = $this->makeProduct(['quantity' => 4]);
        $token = $this->tokenFor($this->makeAdmin(superUser: true), ['mcp:read', 'mcp:write']);

        $payload = $this->callTool($token, 'admin_request', [
            'method' => 'PATCH',
            'path' => 'api/v1/admin-mcp/products/'.$product->id.'/inventory',
            'body' => ['quantity' => 50],
            'idempotency_key' => 'dry-run-through-mcp',
        ], 7);

        $this->assertSame(200, $payload['status']);
        $this->assertTrue($payload['data']['dry_run']);
        $this->assertSame(4, (int) DB::table('ec_products')->where('id', $product->id)->value('quantity'));
    }

    public function test_a_notification_gets_no_body(): void
    {
        $token = $this->tokenFor($this->makeAdmin(superUser: true));

        $this->rpc($token, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertStatus(202);
    }

    /**
     * @return array<string, string>
     */
    protected function initialize(): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => (object) [],
                'clientInfo' => ['name' => 'phpunit', 'version' => '1.0.0'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function rpc(string $token, array $payload): TestResponse
    {
        return $this->postJson(self::ENDPOINT, $payload, $this->authHeaders($token));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function callTool(string $token, string $tool, array $arguments, int $id): array
    {
        $response = $this->rpc($token, [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ])->assertStatus(200);

        $result = $response->json('result');
        $text = $result['content'][0]['text'] ?? '{}';

        return json_decode((string) $text, true) ?: [];
    }
}
