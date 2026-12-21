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
            ->assertSee('Vendor MCP')
            ->assertSee('Connect your store to an AI assistant.')
            ->assertSee($store->name)
            ->assertSee('MCP access')
            ->assertSee('Allowed')
            ->assertSee('Connected apps')
            ->assertSee('Manual tokens')
            ->assertSee('MCP endpoint')
            ->assertSee('Never paste an API token into Claude, ChatGPT or Gemini.')
            ->assertSee('Set up an AI assistant')
            ->assertSee('Claude (Desktop app or claude.ai)')
            ->assertSee('ChatGPT')
            ->assertSee('Gemini')
            ->assertSee('IDE or code editor')
            ->assertSee('Connector credentials')
            ->assertSee('If something goes wrong')
            ->assertSee('Advanced: manual token for programs that run on your own computer')
            ->assertSee(url('/api/v1/vendor-mcp'))
            ->assertSee('<details', false)
            ->assertSee('<summary class="fw-semibold">Set up an AI assistant</summary>', false)
            ->assertSee('<summary class="fw-semibold">Connector credentials</summary>', false)
            ->assertSee('<summary class="fw-semibold">If something goes wrong</summary>', false)
            ->assertDontSee('Connection status')
            ->assertDontSee('Connected status');
    }

    public function test_overview_shows_store_access_and_separate_connection_and_token_counts(): void
    {
        [$vendor, $store] = $this->makeVendor();

        $this->tokenFor($vendor, ['vendor:read']);
        $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);

        $clients = app(OAuthStore::class);
        $tokenService = app(TokenService::class);

        $clients->createClient([
            'client_id' => 'vnd_overview',
            'name' => 'Claude',
            'redirect_uris' => [self::CALLBACK],
        ]);

        $tokenService->issue($vendor, 'vnd_overview', ['vendor:read']);

        $this->actingAs($vendor, 'customer');

        $payload = $this->getJson('/vendor/mcp')->assertOk()->json('data');

        $this->assertSame($store->name, $payload['store']['name']);
        $this->assertTrue($payload['access']['allowed']);
        $this->assertCount(1, $payload['connections']);
        $this->assertCount(3, $payload['tokens']);

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee('Vendor MCP')
            ->assertSee('Store')
            ->assertSee($store->name)
            ->assertSee('MCP access')
            ->assertSee('Allowed')
            ->assertSee('Connected apps')
            ->assertSee('Manual tokens')
            ->assertSee('Set up an AI assistant')
            ->assertSee('Connector credentials')
            ->assertSee('If something goes wrong')
            ->assertSee('Advanced: manual token for programs that run on your own computer')
            ->assertSee('Claude')
            ->assertSee('Revoke');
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

    public function test_client_secret_is_shown_once_after_generation_and_rotation_and_stored_hashed(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();

        // A guest cannot generate connector credentials.
        $this->post('/vendor/mcp/client', [
            'name' => 'Claude Desktop',
            'redirect_uris' => [self::CALLBACK],
        ])->assertRedirect();

        $this->assertSame(0, DB::table('mcp_oauth_preregistered_clients')->count());

        $this->actingAs($vendorA, 'customer');

        // The credential form keeps its CSRF token.
        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee('action="'.route('mcp-vendor-api.vendor.credentials.store').'"', false)
            ->assertSee('name="_token"', false);

        $this->post('/vendor/mcp/client', [
            'name' => 'Claude Desktop',
            'redirect_uris' => [self::CALLBACK],
        ])->assertRedirect('/vendor/mcp');

        $first = session('mcp_client_credentials');

        $this->assertIsArray($first);
        $this->assertStringStartsWith('vnd_', (string) $first['client_id']);
        $this->assertNotSame('', (string) $first['client_secret']);

        // The secret is rendered once, in the flash alert on the next page load.
        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee((string) $first['client_id'])
            ->assertSee((string) $first['client_secret'])
            ->assertSee('Copy these connector credentials now. The client secret will not be shown again.');

        // Refreshing the dashboard no longer shows the secret.
        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee((string) $first['client_id'])
            ->assertDontSee((string) $first['client_secret']);

        $firstRow = DB::table('mcp_oauth_preregistered_clients')
            ->where('client_id', $first['client_id'])
            ->first();

        $this->assertNotNull($firstRow);
        $this->assertSame((int) $vendorA->getKey(), (int) $firstRow->vendor_id);
        $this->assertNotSame($first['client_secret'], $firstRow->secret_hash);
        $this->assertSame(hash('sha256', $first['client_secret']), $firstRow->secret_hash);

        // Rotation also shows the new secret once and stores only its hash.
        $this->post('/vendor/mcp/client', [
            'name' => 'Rotated Desktop',
            'redirect_uris' => [self::CALLBACK],
        ])->assertRedirect('/vendor/mcp');

        $second = session('mcp_client_credentials');

        $this->assertIsArray($second);
        $this->assertStringStartsWith('vnd_', (string) $second['client_id']);
        $this->assertNotSame($first['client_id'], $second['client_id']);
        $this->assertNotSame($first['client_secret'], $second['client_secret']);

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee((string) $second['client_id'])
            ->assertSee((string) $second['client_secret'])
            ->assertDontSee((string) $first['client_secret']);

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee((string) $second['client_id'])
            ->assertDontSee((string) $second['client_secret']);

        $this->assertSame(1, DB::table('mcp_oauth_preregistered_clients')->where('vendor_id', $vendorA->getKey())->count());

        $secondRow = DB::table('mcp_oauth_preregistered_clients')
            ->where('client_id', $second['client_id'])
            ->first();

        $this->assertNotNull($secondRow);
        $this->assertSame((int) $vendorA->getKey(), (int) $secondRow->vendor_id);
        $this->assertNotSame($second['client_secret'], $secondRow->secret_hash);
        $this->assertSame(hash('sha256', $second['client_secret']), $secondRow->secret_hash);

        // Another vendor cannot see the first vendor's credentials.
        $this->actingAs($vendorB, 'customer');

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertDontSee((string) $second['client_id'])
            ->assertDontSee((string) $second['client_secret']);

        $this->assertSame(0, DB::table('mcp_oauth_preregistered_clients')->where('vendor_id', $vendorB->getKey())->count());
    }

    public function test_credential_form_splits_redirect_uris_and_details_anchor_opens_credentials(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee('id="mcp-credentials-form"', false)
            ->assertSee('action="'.route('mcp-vendor-api.vendor.credentials.store').'"', false)
            ->assertSee('name="redirect_uris"', false)
            ->assertDontSee('name="redirect_uris[]"', false)
            ->assertSee('input.name = \'redirect_uris[]\';', false)
            ->assertSee('data-redirect-uri', false)
            ->assertSee('<details id="credentials">', false)
            ->assertSee('href="#credentials"', false)
            ->assertSee('node.open = true;', false)
            ->assertSee("addEventListener('hashchange', openDetailsForHash)", false);

        // Validation redirects keep the submitted lines in the textarea.
        $this->withSession([
            '_old_input' => ['redirect_uris' => ['https://one.example/callback', 'https://two.example/callback']],
        ])->get('/vendor/mcp')
            ->assertOk()
            ->assertSee("https://one.example/callback\nhttps://two.example/callback", false);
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
