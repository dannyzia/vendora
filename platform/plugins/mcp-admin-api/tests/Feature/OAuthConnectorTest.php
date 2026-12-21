<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\OAuth\Pkce;
use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The remote-connector flow: what ChatGPT, Claude and Gemini do before a single
 * tool call exists.
 */
class OAuthConnectorTest extends TestCase
{
    protected const REDIRECT_URI = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '2026_12_05_000001_create_mcp_admin_oauth_clients_table',
            '2026_12_05_000002_create_mcp_admin_oauth_codes_table',
            '2026_12_05_000003_create_mcp_admin_oauth_refresh_tokens_table',
        ] as $migration) {
            $instance = require __DIR__.'/../../database/migrations/'.$migration.'.php';
            $instance->up();
        }
    }

    public function test_authorization_server_metadata_is_discoverable(): void
    {
        $response = $this->getJson('/.well-known/oauth-authorization-server/admin-mcp');

        $response->assertStatus(200)
            ->assertJsonPath('authorization_endpoint', url('/admin-mcp/oauth/authorize'))
            ->assertJsonPath('token_endpoint', url('/admin-mcp/oauth/token'))
            ->assertJsonPath('registration_endpoint', url('/admin-mcp/oauth/register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256'])
            ->assertJsonFragment(['mcp:read'])
            ->assertJsonFragment(['mcp:system']);
    }

    public function test_metadata_is_served_at_the_issuer_subpath_gemini_probes(): void
    {
        // Gemini appends the well-known to the issuer path instead of using RFC 8414
        // path insertion, and treats the first response - even an error - as final.
        $this->getJson('/admin-mcp/.well-known/oauth-authorization-server')
            ->assertStatus(200)
            ->assertJsonPath('issuer', url('/admin-mcp'))
            ->assertJsonPath('authorization_endpoint', url('/admin-mcp/oauth/authorize'));

        $this->getJson('/admin-mcp/.well-known/openid-configuration')
            ->assertStatus(200)
            ->assertJsonPath('issuer', url('/admin-mcp'));
    }

    public function test_protected_resource_metadata_answers_at_the_exact_resource_path(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/api/v1/admin-mcp/mcp')
            ->assertStatus(200)
            ->assertJsonPath('resource', url('/api/v1/admin-mcp/mcp'));
    }

    public function test_protected_resource_metadata_points_at_the_mcp_endpoint(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/api/v1/admin-mcp')
            ->assertStatus(200)
            ->assertJsonPath('resource', url('/api/v1/admin-mcp/mcp'))
            ->assertJsonPath('authorization_servers', [url('/admin-mcp')]);
    }

    public function test_registration_refuses_a_redirect_uri_off_the_allowlist(): void
    {
        $this->postJson('/admin-mcp/oauth/register', [
            'client_name' => 'Rogue',
            'redirect_uris' => ['https://evil.example.com/callback'],
        ])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_redirect_uri');
    }

    public function test_registration_accepts_a_claude_callback(): void
    {
        $this->postJson('/admin-mcp/oauth/register', [
            'client_name' => 'Claude',
            'redirect_uris' => [self::REDIRECT_URI],
        ])
            ->assertStatus(201)
            ->assertJsonPath('token_endpoint_auth_method', 'none')
            ->assertJsonPath('redirect_uris', [self::REDIRECT_URI]);
    }

    public function test_registration_accepts_all_six_gemini_redirect_uris(): void
    {
        // Gemini registers one client carrying every environment/path pair, so a
        // single rejected URI fails the whole registration.
        $uris = [];

        foreach (['', '-sandbox', '-test'] as $environment) {
            foreach (['r', 'a'] as $path) {
                $uris[] = sprintf(
                    'https://oauth-redirect%s.googleusercontent.com/%s/user_bound_custom-mcp-probe-connector',
                    $environment,
                    $path
                );
            }
        }

        $this->postJson('/admin-mcp/oauth/register', [
            'client_name' => 'Google',
            'redirect_uris' => $uris,
            'response_types' => ['code'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_method' => 'client_secret_post',
        ])
            ->assertStatus(201)
            ->assertJsonCount(6, 'redirect_uris')
            ->assertJsonPath('token_endpoint_auth_method', 'client_secret_post')
            ->assertJsonStructure(['client_id', 'client_secret']);
    }

    public function test_registration_refuses_a_google_lookalike_host(): void
    {
        $this->postJson('/admin-mcp/oauth/register', [
            'client_name' => 'Rogue',
            'redirect_uris' => ['https://oauth-redirect.googleusercontent.com.evil.example/r/x'],
        ])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_redirect_uri');
    }

    public function test_authorize_sends_an_anonymous_browser_to_the_admin_login(): void
    {
        $clientId = $this->register();

        $this->get('/admin-mcp/oauth/authorize?'.http_build_query($this->authorizeParams($clientId)))
            ->assertStatus(302)
            ->assertRedirectContains('login');
    }

    public function test_authorize_renders_the_consent_screen_for_a_super_admin(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $clientId = $this->register('Claude Desktop');

        $this->actingAs($admin)
            ->get('/admin-mcp/oauth/authorize?'.http_build_query($this->authorizeParams($clientId)))
            ->assertStatus(200)
            ->assertSee('Claude Desktop')
            ->assertSee($admin->email);
    }

    public function test_consent_issues_a_code_that_exchanges_for_a_scoped_token(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $clientId = $this->register();
        $verifier = Str::random(64);

        $response = $this->actingAs($admin)->post('/admin-mcp/oauth/authorize', array_merge(
            $this->authorizeParams($clientId, Pkce::challenge($verifier)),
            ['decision' => 'approve', 'scopes' => ['mcp:write']]
        ));

        $response->assertStatus(302);

        $code = $this->queryParam((string) $response->headers->get('Location'), 'code');

        $this->assertNotEmpty($code);

        $token = $this->postJson('/admin-mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ]);

        $token->assertStatus(200)
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('scope', 'mcp:read mcp:write');

        $abilities = DB::table('personal_access_tokens')
            ->where('id', DB::table('mcp_admin_oauth_refresh_tokens')->value('access_token_id'))
            ->value('abilities');

        $this->assertSame(['mcp:read', 'mcp:write'], json_decode((string) $abilities, true));
        $this->assertSame((int) $admin->getKey(), (int) DB::table('mcp_admin_oauth_refresh_tokens')->value('user_id'));
    }

    public function test_a_confidential_client_must_present_its_secret_to_exchange(): void
    {
        // Gemini registers with token_endpoint_auth_method=client_secret_post, so the
        // code exchange carries a secret that has to be verified.
        $admin = $this->makeAdmin(superUser: true);
        $redirect = 'https://oauth-redirect.googleusercontent.com/r/user_bound_custom-mcp-probe';
        $verifier = Str::random(64);

        $registration = $this->postJson('/admin-mcp/oauth/register', [
            'client_name' => 'Google',
            'redirect_uris' => [$redirect],
            'token_endpoint_auth_method' => 'client_secret_post',
        ])->assertStatus(201)->json();

        $clientId = (string) $registration['client_id'];
        $secret = (string) $registration['client_secret'];

        $response = $this->actingAs($admin)->post('/admin-mcp/oauth/authorize', array_merge(
            $this->authorizeParams($clientId, Pkce::challenge($verifier)),
            ['redirect_uri' => $redirect, 'decision' => 'approve', 'scopes' => ['mcp:write']]
        ));

        $response->assertStatus(302);
        $code = $this->queryParam((string) $response->headers->get('Location'), 'code');

        $payload = [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'code' => $code,
            'code_verifier' => $verifier,
        ];

        $this->postJson('/admin-mcp/oauth/token', $payload + ['client_secret' => 'wrong-secret'])
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_client');

        $this->postJson('/admin-mcp/oauth/token', $payload + ['client_secret' => $secret])
            ->assertStatus(200)
            ->assertJsonPath('token_type', 'Bearer');
    }

    public function test_a_replayed_authorization_code_is_refused(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $clientId = $this->register();
        $verifier = Str::random(64);
        $code = $this->consent($admin, $clientId, $verifier);

        $payload = [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ];

        $this->postJson('/admin-mcp/oauth/token', $payload)->assertStatus(200);
        $this->postJson('/admin-mcp/oauth/token', $payload)
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');
    }

    public function test_refresh_rotates_and_the_old_token_dies(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $clientId = $this->register();
        $verifier = Str::random(64);
        $code = $this->consent($admin, $clientId, $verifier);

        $first = $this->postJson('/admin-mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ])->json();

        $second = $this->postJson('/admin-mcp/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $first['refresh_token'],
        ])->assertStatus(200)->json();

        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);

        // Replaying the rotated refresh token revokes the whole family.
        $this->postJson('/admin-mcp/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $first['refresh_token'],
        ])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');

        // Family revocation deleted the access token; drop the cached guard of the
        // earlier call so this assertion sees the database, as a real request would.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/admin-mcp/health', $this->authHeaders($second['access_token']))
            ->assertStatus(401);
    }

    public function test_revocation_kills_the_family_and_its_access_token(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $clientId = $this->register();
        $verifier = Str::random(64);
        $code = $this->consent($admin, $clientId, $verifier);

        $token = $this->postJson('/admin-mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ])->json();

        $this->getJson('/api/v1/admin-mcp/health', $this->authHeaders($token['access_token']))
            ->assertStatus(200);

        $this->postJson('/admin-mcp/oauth/revoke', [
            'token' => $token['refresh_token'],
        ])->assertStatus(200);

        $this->assertSame(0, DB::table('personal_access_tokens')->count(), 'revocation must delete the access token row');
        $this->assertNotNull(DB::table('mcp_admin_oauth_refresh_tokens')->value('revoked_at'));

        // The cached request guard of an earlier call in this process would otherwise
        // keep resolving the deleted token; a real request never shares that state.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/admin-mcp/health', $this->authHeaders($token['access_token']))
            ->assertStatus(401);
    }

    public function test_pkce_is_mandatory_at_token_exchange(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $clientId = $this->register();
        $verifier = Str::random(64);
        $code = $this->consent($admin, $clientId, $verifier);

        $this->postJson('/admin-mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'code' => $code,
            'code_verifier' => Str::random(64),
        ])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');
    }

    protected function register(string $name = 'Claude'): string
    {
        return (string) $this->postJson('/admin-mcp/oauth/register', [
            'client_name' => $name,
            'redirect_uris' => [self::REDIRECT_URI],
        ])->assertStatus(201)->json('client_id');
    }

    /**
     * @return array<string, string>
     */
    protected function authorizeParams(string $clientId, ?string $challenge = null): array
    {
        return [
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'response_type' => 'code',
            'scope' => 'mcp:read mcp:write',
            'state' => 'state-'.Str::random(8),
            'code_challenge' => $challenge ?? Pkce::challenge(Str::random(64)),
            'code_challenge_method' => 'S256',
        ];
    }

    protected function consent(object $admin, string $clientId, string $verifier): string
    {
        $response = $this->actingAs($admin)->post('/admin-mcp/oauth/authorize', array_merge(
            $this->authorizeParams($clientId, Pkce::challenge($verifier)),
            ['decision' => 'approve']
        ));

        $response->assertStatus(302);

        return (string) $this->queryParam((string) $response->headers->get('Location'), 'code');
    }

    protected function queryParam(string $url, string $key): ?string
    {
        $query = (string) parse_url($url, PHP_URL_QUERY);
        parse_str($query, $params);

        return isset($params[$key]) ? (string) $params[$key] : null;
    }
}
