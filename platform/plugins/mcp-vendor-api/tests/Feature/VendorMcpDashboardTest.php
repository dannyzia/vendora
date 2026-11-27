<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Base\Facades\DashboardMenu;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Botble\McpVendorApi\OAuth\TokenService;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The connector dashboard: the URL to paste, the optional client credentials a
 * connector may ask for, and one-at-a-time revocation of connected apps.
 */
class VendorMcpDashboardTest extends TestCase
{
    protected const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    public function test_dashboard_exposes_the_connector_url_instructions_and_warning(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $response = $this->getJson('/vendor/mcp')
            ->assertOk()
            ->assertJsonPath('data.connector.url', url('/api/v1/vendor-mcp'))
            ->assertJsonPath('data.client.credentials', [])
            ->assertJsonPath('data.connections', [])
            ->assertJsonPath('data.store.id', $store->id)
            ->assertJsonStructure([
                'data' => [
                    'connector' => ['url', 'steps', 'warning'],
                    'client' => ['credentials', 'suggested_redirect_uris', 'max_redirect_uris'],
                ],
            ]);

        $this->assertNotEmpty($response->json('data.connector.steps'));
        $this->assertStringContainsString('warning', (string) $response->json('data.connector.warning'));
        $this->assertContains(self::CALLBACK, $response->json('data.client.suggested_redirect_uris'));

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee('Connect your AI assistant to your store')
            ->assertSee('Step 1. Copy your connector URL')
            ->assertSee('Claude (Desktop app or claude.ai)')
            ->assertSee('ChatGPT')
            ->assertSee('Gemini')
            ->assertSee('IDE or code editor')
            ->assertSee('Connector credentials')
            ->assertSee('Connected apps')
            ->assertSee('Advanced: manual token for programs that run on your own computer')
            ->assertSee(url('/api/v1/vendor-mcp'));
    }

    public function test_vendor_dashboard_menu_registers_mcp_entry(): void
    {
        $items = DashboardMenu::getAll('vendor');

        $this->assertTrue($items->has('mcp-vendor-api.vendor.index'));

        $item = $items->get('mcp-vendor-api.vendor.index');

        $this->assertSame('MCP', $item['name']);
        $this->assertSame(route('mcp-vendor-api.vendor.index'), $item['url']);
        $this->assertSame('ti ti-plug', $item['icon']);
    }

    public function test_vendor_generates_connector_credentials_and_sees_the_secret_once(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $response = $this->postJson('/vendor/mcp/client', [
            'name' => 'Claude Desktop',
            'redirect_uris' => [self::CALLBACK],
        ])->assertCreated();

        $clientId = (string) $response->json('data.client.client_id');
        $secret = (string) $response->json('data.client.client_secret');

        $this->assertStringStartsWith('vnd_', $clientId);
        $this->assertNotSame('', $secret);
        $this->assertSame([self::CALLBACK], $response->json('data.client.redirect_uris'));

        $listed = $this->getJson('/vendor/mcp')->assertOk();

        $this->assertSame($clientId, $listed->json('data.client.credentials.0.client_id'));
        $this->assertSame('Claude Desktop', $listed->json('data.client.credentials.0.name'));
        $this->assertTrue($listed->json('data.client.credentials.0.has_secret'));
        $this->assertArrayNotHasKey('client_secret', $listed->json('data.client.credentials.0'));
        $this->assertArrayNotHasKey('secret_hash', $listed->json('data.client.credentials.0'));

        // The credential is a confidential client pinned to this vendor.
        $client = app(OAuthStore::class)->findClient($clientId);

        $this->assertNotNull($client);
        $this->assertSame('preregistered', $client['source']);
        $this->assertSame((int) $vendor->getKey(), $client['vendor_id']);
        $this->assertNotNull($client['secret_hash']);
    }

    public function test_secret_is_flashed_to_the_page_without_being_stored_in_clear(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $response = $this->post('/vendor/mcp/client', [
            'name' => 'Claude Desktop',
            'redirect_uris' => [self::CALLBACK],
        ])->assertRedirect('/vendor/mcp');

        $secret = (string) session('mcp_client_credentials.client_secret');

        $this->assertNotSame('', $secret);

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee($secret);

        $row = DB::table('mcp_oauth_preregistered_clients')->first();

        $this->assertNotSame($secret, $row->secret_hash);
        $this->assertSame(hash('sha256', $secret), $row->secret_hash);
    }

    public function test_connector_credentials_reject_a_uri_outside_the_allowlist(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->postJson('/vendor/mcp/client', [
            'redirect_uris' => ['https://evil.example/callback'],
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_redirect_uri');

        $this->postJson('/vendor/mcp/client', [
            'redirect_uris' => [],
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('mcp_oauth_preregistered_clients')->count());
    }

    public function test_rotating_credentials_retires_the_previous_client_and_its_grants(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $first = $this->postJson('/vendor/mcp/client', [
            'redirect_uris' => [self::CALLBACK],
        ])->assertCreated()->json('data.client');

        $tokens = app(TokenService::class)->issue($vendor, (string) $first['client_id'], ['vendor:read']);

        $this->assertSame(1, DB::table('mcp_oauth_refresh_tokens')->whereNull('revoked_at')->count());

        $second = $this->postJson('/vendor/mcp/client', [
            'name' => 'Rotated',
            'redirect_uris' => [self::CALLBACK],
        ])->assertCreated()->json('data.client');

        $this->assertNotSame($first['client_id'], $second['client_id']);
        $this->assertNotSame($first['client_secret'], $second['client_secret']);

        $store = app(OAuthStore::class);

        $this->assertNull($store->findClient((string) $first['client_id']));
        $this->assertNotNull($store->findClient((string) $second['client_id']));
        $this->assertSame(0, DB::table('mcp_oauth_refresh_tokens')->whereNull('revoked_at')->count());
        $this->assertSame(0, $vendor->tokens()->count());

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $tokens['access_token']))
            ->assertStatus(401);
    }

    public function test_connections_list_granted_scopes_and_only_the_vendors_own_grants(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();

        $store = app(OAuthStore::class);
        $tokens = app(TokenService::class);

        $store->createClient([
            'client_id' => 'vnd_alpha',
            'name' => 'Claude',
            'redirect_uris' => [self::CALLBACK],
        ]);

        $tokens->issue($vendorA, 'vnd_alpha', ['vendor:read', 'vendor:orders']);

        $store->createClient([
            'client_id' => 'vnd_beta',
            'name' => 'Other vendor app',
            'redirect_uris' => [self::CALLBACK],
        ]);

        $tokens->issue($vendorB, 'vnd_beta', ['vendor:read']);

        $this->actingAs($vendorA, 'customer');

        $response = $this->getJson('/vendor/mcp')->assertOk();

        $this->assertCount(1, $response->json('data.connections'));
        $this->assertSame('Claude', $response->json('data.connections.0.client_name'));
        $this->assertSame('vnd_alpha', $response->json('data.connections.0.client_id'));
        $this->assertSame(['vendor:read', 'vendor:orders'], $response->json('data.connections.0.scopes'));
        $this->assertSame(1, $response->json('data.connections.0.access_tokens'));
        $this->assertNotNull($response->json('data.connections.0.connected_at'));
    }

    public function test_vendor_revokes_one_connection_without_touching_another(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();

        $store = app(OAuthStore::class);
        $tokenService = app(TokenService::class);

        $store->createClient([
            'client_id' => 'vnd_alpha',
            'name' => 'Claude',
            'redirect_uris' => [self::CALLBACK],
        ]);

        $ownTokens = $tokenService->issue($vendorA, 'vnd_alpha', ['vendor:read']);

        $store->createClient([
            'client_id' => 'vnd_beta',
            'name' => 'Other vendor app',
            'redirect_uris' => [self::CALLBACK],
        ]);

        $otherTokens = $tokenService->issue($vendorB, 'vnd_beta', ['vendor:read']);

        $ownFamily = (string) DB::table('mcp_oauth_refresh_tokens')
            ->where('client_id', 'vnd_alpha')
            ->value('family_id');

        $otherFamily = (string) DB::table('mcp_oauth_refresh_tokens')
            ->where('client_id', 'vnd_beta')
            ->value('family_id');

        $this->actingAs($vendorA, 'customer');

        // Another vendor's family is not found, and revoking it changes nothing.
        $this->deleteJson('/vendor/mcp/connections/'.$otherFamily)
            ->assertStatus(404)
            ->assertJsonPath('code', 'connection_not_found');

        // Both families are still live: the refused call changed nothing.
        $this->assertSame(2, DB::table('mcp_oauth_refresh_tokens')->whereNull('revoked_at')->count());

        $this->deleteJson('/vendor/mcp/connections/'.$ownFamily)
            ->assertOk()
            ->assertJsonPath('data.revoked', true)
            ->assertJsonPath('data.connections', []);

        $this->assertSame(
            0,
            DB::table('mcp_oauth_refresh_tokens')->where('family_id', $ownFamily)->whereNull('revoked_at')->count()
        );

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $ownTokens['access_token']))
            ->assertStatus(401);

        // The other vendor is untouched and still signed in.
        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $otherTokens['access_token']))
            ->assertOk();

        $this->assertSame(
            1,
            DB::table('mcp_oauth_refresh_tokens')->where('family_id', $otherFamily)->whereNull('revoked_at')->count()
        );
    }
}
