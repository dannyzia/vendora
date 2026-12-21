<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Botble\McpVendorApi\OAuth\Pkce;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The connector OAuth server: discovery, registration, consent, PKCE exchange,
 * refresh rotation and revocation — all scoped to the session's own vendor.
 */
class VendorOAuthTest extends TestCase
{
    protected const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    public function test_discovery_document_offers_s256_only_and_lists_offline_access(): void
    {
        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('issuer', rtrim(url('/'), '/'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256'])
            ->assertJsonPath('grant_types_supported', ['authorization_code', 'refresh_token'])
            ->assertJsonPath('token_endpoint_auth_methods_supported', [
                'none',
                'client_secret_post',
                'client_secret_basic',
            ])
            ->assertJsonPath('scopes_supported', [
                'vendor:read',
                'vendor:write',
                'vendor:products',
                'vendor:orders',
                'vendor:inventory',
                'vendor:payouts',
                'offline_access',
            ])
            ->assertJsonStructure([
                'registration_endpoint',
                'authorization_endpoint',
                'token_endpoint',
                'revocation_endpoint',
            ]);
    }

    public function test_protected_resource_metadata_points_at_the_vendor_mcp_and_authorization_server(): void
    {
        $metadataUrl = url('/.well-known/oauth-protected-resource/api/v1/vendor-mcp');

        $this->getJson('/.well-known/oauth-protected-resource/api/v1/vendor-mcp')
            ->assertOk()
            ->assertJsonPath('resource', url('/api/v1/vendor-mcp'))
            ->assertJsonPath('authorization_servers', [rtrim(url('/'), '/')])
            ->assertJsonPath('bearer_methods_supported', ['header'])
            ->assertJsonPath('scopes_supported', [
                'vendor:read',
                'vendor:write',
                'vendor:products',
                'vendor:orders',
                'vendor:inventory',
                'vendor:payouts',
                'offline_access',
            ])
            ->assertJsonPath('resource_name', 'Vendora Vendor MCP');

        $this->assertNotSame('', $metadataUrl);
    }

    public function test_anonymous_protocol_request_gets_a_bearer_challenge_with_the_metadata_url(): void
    {
        $metadataUrl = url('/.well-known/oauth-protected-resource/api/v1/vendor-mcp');

        $response = $this->postJson('/api/v1/vendor-mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ])->assertStatus(401)
            ->assertJsonPath('code', 'access_token_required')
            ->assertJsonPath('resource_metadata', $metadataUrl);

        $header = (string) $response->headers->get('WWW-Authenticate');

        $this->assertStringContainsString('Bearer', $header);
        $this->assertStringContainsString('resource_metadata="'.$metadataUrl.'"', $header);

        // An invalid bearer token gets the same challenge so a client can re-authorize.
        $invalid = $this->postJson('/api/v1/vendor-mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
        ], $this->authHeaders('not-a-real-token'))->assertStatus(401);

        $this->assertStringContainsString(
            'resource_metadata="'.$metadataUrl.'"',
            (string) $invalid->headers->get('WWW-Authenticate')
        );
    }

    public function test_registration_accepts_allowlisted_and_loopback_redirects(): void
    {
        $claude = $this->registerClient();

        $this->assertStringStartsWith('vnd_', $claude['client_id']);
        $this->assertSame([self::CALLBACK], $claude['redirect_uris']);
        $this->assertSame('none', $claude['token_endpoint_auth_method']);
        $this->assertArrayNotHasKey('client_secret', $claude);

        $native = $this->registerClient([
            'redirect_uris' => ['http://127.0.0.1:53921/callback'],
        ]);

        $this->assertSame(['http://127.0.0.1:53921/callback'], $native['redirect_uris']);
    }

    public function test_registration_rejects_redirects_outside_the_allowlist(): void
    {
        $this->postJson('/oauth/register', [
            'client_name' => 'Unknown host',
            'redirect_uris' => ['https://evil.example/steal'],
            'token_endpoint_auth_method' => 'none',
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/oauth/register', [
            'redirect_uris' => ['http://example.com/callback'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/oauth/register', [
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback/extra'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');

        $this->assertSame(0, DB::table('mcp_oauth_clients')->count());
    }

    public function test_guest_is_sent_to_sign_in_before_consent(): void
    {
        $client = $this->registerClient();

        $this->get('/oauth/authorize?'.http_build_query($this->authorizeQuery($client, $this->verifier())))
            ->assertRedirect();
    }

    public function test_consent_screen_names_the_redirect_host(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();

        $this->actingAs($vendor, 'customer')
            ->get('/oauth/authorize?'.http_build_query($this->authorizeQuery($client, $this->verifier())))
            ->assertOk()
            ->assertSee('claude.ai')
            ->assertSee(self::CALLBACK)
            ->assertSee('vendor:read');
    }

    public function test_code_flow_issues_a_one_hour_read_scoped_token(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $code = $this->approve($vendor, $client, $verifier);

        $response = $this->exchange($client, $code, $verifier)
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 3600)
            ->assertJsonPath('scope', 'vendor:read');

        $access = (string) $response->json('access_token');
        $this->assertNotSame('', $access);
        $this->assertIsString($response->json('refresh_token'));

        $token = $vendor->tokens()->where('name', 'mcp-oauth:'.$client['client_id'])->first();

        $this->assertNotNull($token);
        $this->assertSame(['vendor:read'], (array) $token->abilities);
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->between(now()->addMinutes(59), now()->addMinutes(61)));

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($access))->assertOk();
    }

    public function test_pkce_verification_failure_does_not_burn_the_code(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $code = $this->approve($vendor, $client, $verifier);

        $this->exchange($client, $code, Str::random(64))
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');

        // A failed verifier must not consume the code; the real client can retry.
        $this->exchange($client, $code, $verifier)->assertOk();
    }

    public function test_an_authorization_code_cannot_be_replayed(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $code = $this->approve($vendor, $client, $verifier);

        $first = $this->exchange($client, $code, $verifier)->assertOk()->json();

        $this->exchange($client, $code, $verifier)
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');

        // Replay revokes everything the code produced.
        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $first['access_token']))
            ->assertStatus(401);

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $first['refresh_token'],
            'client_id' => $client['client_id'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_redirect_uri_must_match_the_authorization_request(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $code = $this->approve($vendor, $client, $verifier);

        $this->exchange($client, $code, $verifier, [
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback/other',
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_refresh_token_rotates_and_a_replay_revokes_the_family(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $first = $this->exchange($client, $this->approve($vendor, $client, $verifier), $verifier)
            ->assertOk()
            ->json();

        $second = $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $first['refresh_token'],
            'client_id' => $client['client_id'],
        ])->assertOk()->json();

        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->assertNotSame($first['access_token'], $second['access_token']);

        // The rotated-away access token is dead immediately.
        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $first['access_token']))
            ->assertStatus(401);

        // Presenting the old refresh token again is replay: the whole family dies.
        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $first['refresh_token'],
            'client_id' => $client['client_id'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $second['access_token']))
            ->assertStatus(401);

        $this->assertSame(
            0,
            DB::table('mcp_oauth_refresh_tokens')->whereNull('revoked_at')->count()
        );
    }

    public function test_a_client_cannot_widen_access_without_the_vendor_ticking_it(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        // The client asks for everything; the vendor ticks nothing.
        $code = $this->approve($vendor, $client, $verifier, [
            'scope' => 'vendor:read vendor:write vendor:payouts offline_access',
        ]);

        $response = $this->exchange($client, $code, $verifier)->assertOk();

        $this->assertSame('vendor:read', $response->json('scope'));

        $access = (string) $response->json('access_token');

        // Read works; a write route is refused by the ability middleware.
        $this->getJson('/api/v1/vendor-mcp/products', $this->authHeaders($access))->assertOk();
        $this->patchJson('/api/v1/vendor-mcp/store', [], $this->authHeaders($access))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
        $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 40], $this->authHeaders($access))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    public function test_consent_can_grant_full_store_write_and_payouts(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $code = $this->approve(
            $vendor,
            $client,
            $verifier,
            ['scope' => 'vendor:read'],
            ['vendor:write', 'vendor:payouts']
        );

        $response = $this->exchange($client, $code, $verifier)->assertOk();

        $this->assertSame('vendor:read vendor:write vendor:payouts', $response->json('scope'));

        $token = $vendor->tokens()->where('name', 'mcp-oauth:'.$client['client_id'])->first();
        $this->assertSame(['vendor:read', 'vendor:write', 'vendor:payouts'], (array) $token->abilities);

        $access = (string) $response->json('access_token');

        // Store profile edits, payout reads and withdrawals are all reachable now.
        $this->patchJson('/api/v1/vendor-mcp/store', ['vacation_mode' => true], $this->authHeaders($access))
            ->assertOk()
            ->assertJsonPath('data.vacation_mode', true);

        $this->getJson('/api/v1/vendor-mcp/revenues', $this->authHeaders($access))->assertOk();

        $this->postJson('/api/v1/vendor-mcp/withdrawals', ['amount' => 40], $this->authHeaders($access))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'pending');

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($access))
            ->assertOk()
            ->assertJsonPath('data.capabilities.write', true)
            ->assertJsonPath('data.capabilities.payouts', true);
    }

    public function test_consent_can_opt_into_the_order_scope(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $code = $this->approve(
            $vendor,
            $client,
            $verifier,
            ['scope' => 'vendor:read vendor:orders'],
            ['vendor:orders']
        );

        $response = $this->exchange($client, $code, $verifier)->assertOk();

        $this->assertSame('vendor:read vendor:orders', $response->json('scope'));

        $this->getJson('/api/v1/vendor-mcp/orders', $this->authHeaders((string) $response->json('access_token')))
            ->assertOk();
    }

    public function test_preregistered_client_is_bound_to_its_owning_vendor(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();
        $verifier = $this->verifier();

        $clientId = 'prereg-'.Str::random(12);

        app(OAuthStore::class)->preregister(
            (int) $vendorA->getKey(),
            $clientId,
            [self::CALLBACK],
            null,
            'Claude for vendor A'
        );

        $client = ['client_id' => $clientId, 'redirect_uris' => [self::CALLBACK]];

        $denied = $this->actingAs($vendorB, 'customer')
            ->get('/oauth/authorize?'.http_build_query($this->authorizeQuery($client, $verifier)));

        $denied->assertRedirect();
        $this->assertStringContainsString('error=access_denied', (string) $denied->headers->get('Location'));

        $this->actingAs($vendorA, 'customer')
            ->get('/oauth/authorize?'.http_build_query($this->authorizeQuery($client, $verifier)))
            ->assertOk();
    }

    public function test_a_code_issued_to_one_client_cannot_be_exchanged_by_another(): void
    {
        [$vendorA] = $this->makeVendor();
        $clientA = $this->registerClient(['client_name' => 'Client A']);
        $clientB = $this->registerClient(['client_name' => 'Client B']);
        $verifier = $this->verifier();

        $code = $this->approve($vendorA, $clientA, $verifier);

        $this->exchange($clientB, $code, $verifier)
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');
    }

    public function test_another_vendors_refresh_token_cannot_be_used_by_a_different_client(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();
        $clientA = $this->registerClient(['client_name' => 'Client A']);
        $clientB = $this->registerClient(['client_name' => 'Client B']);
        $verifier = $this->verifier();

        $tokens = $this->exchange($clientA, $this->approve($vendorA, $clientA, $verifier), $verifier)
            ->assertOk()
            ->json();

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
            'client_id' => $clientB['client_id'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        // Still usable by its own client.
        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
            'client_id' => $clientA['client_id'],
        ])->assertOk();

        $this->assertNotNull($vendorB->getKey());
    }

    public function test_confidential_client_must_present_its_secret(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient(['token_endpoint_auth_method' => 'client_secret_post']);
        $verifier = $this->verifier();

        $this->assertArrayHasKey('client_secret', $client);

        $code = $this->approve($vendor, $client, $verifier);

        $this->exchange($client, $code, $verifier)
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_client');

        $this->exchange($client, $code, $verifier, ['client_secret' => 'wrong-secret'])
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_client');

        $basic = base64_encode($client['client_id'].':'.$client['client_secret']);

        $this->withHeaders(['Authorization' => 'Basic '.$basic])
            ->post('/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::CALLBACK,
                'code_verifier' => $verifier,
            ])
            ->assertOk();
    }

    public function test_revocation_endpoint_kills_the_access_token_and_the_family(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $tokens = $this->exchange($client, $this->approve($vendor, $client, $verifier), $verifier)
            ->assertOk()
            ->json();

        $this->post('/oauth/revoke', ['token' => $tokens['access_token']])->assertStatus(200);

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $tokens['access_token']))
            ->assertStatus(401);

        $this->post('/oauth/revoke', ['token' => $tokens['refresh_token']])->assertStatus(200);

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
            'client_id' => $client['client_id'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_suspending_a_vendor_purges_oauth_tokens_and_codes(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();
        $verifier = $this->verifier();

        $tokens = $this->exchange($client, $this->approve($vendor, $client, $verifier), $verifier)
            ->assertOk()
            ->json();

        $this->assertSame(1, DB::table('mcp_oauth_refresh_tokens')->count());

        $this->deactivateVendor($vendor);

        // The family row is kept as an audit trail but revoked; nothing is live.
        $this->assertSame(0, DB::table('mcp_oauth_refresh_tokens')->whereNull('revoked_at')->count());
        $this->assertSame(0, DB::table('mcp_oauth_codes')->count());
        $this->assertSame(0, $vendor->tokens()->count());

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders((string) $tokens['access_token']))
            ->assertStatus(401);
    }

    public function test_unused_dynamic_clients_are_prunable(): void
    {
        $client = $this->registerClient();

        DB::table('mcp_oauth_clients')
            ->where('client_id', $client['client_id'])
            ->update(['created_at' => now()->subDays(45)]);

        $store = app(OAuthStore::class);

        $this->assertSame(1, $store->pruneUnusedClients(30));
        $this->assertNull($store->findClient($client['client_id']));
    }

    public function test_an_authorize_request_for_another_resource_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $client = $this->registerClient();

        $response = $this->actingAs($vendor, 'customer')
            ->get('/oauth/authorize?'.http_build_query($this->authorizeQuery(
                $client,
                $this->verifier(),
                ['resource' => 'https://other.example/mcp']
            )));

        $response->assertRedirect();
        $this->assertStringContainsString('error=invalid_target', (string) $response->headers->get('Location'));
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function registerClient(array $overrides = []): array
    {
        return $this->postJson('/oauth/register', array_merge([
            'client_name' => 'Claude',
            'redirect_uris' => [self::CALLBACK],
            'token_endpoint_auth_method' => 'none',
        ], $overrides))->assertCreated()->json();
    }

    protected function verifier(): string
    {
        return Str::random(64);
    }

    /**
     * @param  array<string, mixed>  $client
     * @param  array<string, mixed>  $overrides
     * @return array<string, string>
     */
    protected function authorizeQuery(array $client, string $verifier, array $overrides = []): array
    {
        return array_merge([
            'response_type' => 'code',
            'client_id' => $client['client_id'],
            'redirect_uri' => $client['redirect_uris'][0],
            'scope' => 'vendor:read',
            'state' => 'state-123',
            'code_challenge' => Pkce::challenge($verifier),
            'code_challenge_method' => 'S256',
        ], $overrides);
    }

    /**
     * Approve consent as the vendor and return the issued code.
     *
     * @param  array<string, mixed>  $client
     * @param  array<string, mixed>  $overrides
     * @param  string[]  $consented
     */
    protected function approve(
        Vendor $vendor,
        array $client,
        string $verifier,
        array $overrides = [],
        array $consented = []
    ): string {
        $payload = $this->authorizeQuery($client, $verifier, $overrides);
        $payload['decision'] = 'approve';

        if ($consented !== []) {
            $payload['scopes'] = $consented;
        }

        $response = $this->actingAs($vendor, 'customer')->post('/oauth/authorize', $payload);
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);

        if (isset($params['error'])) {
            $this->fail('Authorization was refused: '.$location);
        }

        $this->assertSame('state-123', $params['state'] ?? null);
        $this->assertArrayHasKey('code', $params);

        return (string) $params['code'];
    }

    /**
     * @param  array<string, mixed>  $client
     * @param  array<string, mixed>  $overrides
     */
    protected function exchange(
        array $client,
        string $code,
        string $verifier,
        array $overrides = []
    ): TestResponse {
        return $this->post('/oauth/token', array_merge([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $client['redirect_uris'][0],
            'client_id' => $client['client_id'],
            'code_verifier' => $verifier,
        ], $overrides));
    }
}
