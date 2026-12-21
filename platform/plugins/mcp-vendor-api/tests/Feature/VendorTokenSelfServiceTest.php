<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The zero-SSH surface: a vendor signed into their own account copies the setup,
 * generates a token, rotates it and revokes it — and can never reach another vendor's.
 */
class VendorTokenSelfServiceTest extends TestCase
{
    public function test_vendor_sees_setup_details_without_a_plaintext_token(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->getJson('/vendor/mcp')
            ->assertOk()
            ->assertJsonPath('data.access.allowed', true)
            ->assertJsonPath('data.store.id', $store->id)
            ->assertJsonPath('data.vendor.id', $vendor->id)
            ->assertJsonPath('data.tokens', [])
            ->assertJsonPath('data.setup.endpoint', url('/api/v1/vendor-mcp'))
            ->assertJsonMissingPath('data.token');
    }

    public function test_self_service_page_renders(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee('Vendor MCP')
            ->assertSee('Connect your store to an AI assistant.')
            ->assertSee($store->name)
            ->assertSee('MCP access')
            ->assertSee('Allowed')
            ->assertSee('MCP endpoint')
            ->assertSee(url('/api/v1/vendor-mcp'));
    }

    public function test_token_form_explains_defaults_and_plaintext_is_flashed_once(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->post('/vendor/mcp/tokens', [])
            ->assertRedirect('/vendor/mcp');

        $plainText = (string) session('mcp_plain_token');
        $this->assertNotSame('', $plainText);

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee($plainText)
            ->assertSee('Copy this token now. It will not be shown again.')
            ->assertSee('Expires in days (0 = never)')
            ->assertSee('Use a short expiry for temporary access.')
            ->assertSee('Scopes control what the token can do.')
            ->assertSee('Read store, product, order and subscription data.');

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertDontSee($plainText);

        $token = $vendor->tokens()->first();

        $this->assertNotNull($token);
        $this->assertSame($this->allAbilities(), $token->abilities);
        $this->assertNull($token->expires_at);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/vendor/mcp')->assertRedirect();
    }

    public function test_vendor_generates_a_working_token_and_rotates_it(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $first = $this->postJson('/vendor/mcp/tokens', [])
            ->assertCreated()
            ->assertJsonPath('data.token.name', 'vendor-mcp');

        $firstPlain = $first->json('data.token.plain_text');
        $this->assertIsString($firstPlain);
        $this->assertNotSame('', $firstPlain);
        $this->assertNull($first->json('data.token.expires_at'));

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($firstPlain))->assertOk();

        // Back to the browser session to rotate the credential.
        $this->actingAs($vendor, 'customer');

        $second = $this->postJson('/vendor/mcp/tokens', ['abilities' => ['vendor:read']])
            ->assertCreated();

        $secondPlain = $second->json('data.token.plain_text');

        $this->assertNotSame($firstPlain, $secondPlain);
        $this->assertSame(1, $vendor->tokens()->count());

        $this->forgetAuthSession();

        // The rotated value is dead; the new one works.
        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($firstPlain))->assertStatus(401);
        $this->getJson('/api/v1/vendor-mcp/health', $this->authHeaders($secondPlain))->assertOk();
    }

    public function test_vendor_created_token_carries_the_scopes_it_asked_for(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $response = $this->postJson('/vendor/mcp/tokens', ['abilities' => ['vendor:orders']])
            ->assertCreated();

        $plain = $response->json('data.token.plain_text');

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/orders', $this->authHeaders($plain))->assertOk();
        $this->getJson('/api/v1/vendor-mcp/products', $this->authHeaders($plain))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    public function test_unknown_ability_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->postJson('/vendor/mcp/tokens', ['abilities' => ['vendor:everything']])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_abilities');
    }

    public function test_vendor_revokes_their_own_token(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $response = $this->postJson('/vendor/mcp/tokens', [])->assertCreated();
        $tokenId = $response->json('data.token.id');

        $this->deleteJson('/vendor/mcp/tokens/'.$tokenId)
            ->assertOk()
            ->assertJsonPath('data.revoked', true)
            ->assertJsonPath('data.tokens', []);

        $this->assertSame(0, $vendor->tokens()->count());
    }

    public function test_vendor_revokes_every_token_at_once(): void
    {
        [$vendor] = $this->makeVendor();
        $this->tokenFor($vendor);
        $this->tokenFor($vendor, ['vendor:orders']);
        $this->actingAs($vendor, 'customer');

        $this->deleteJson('/vendor/mcp/tokens')
            ->assertOk()
            ->assertJsonPath('data.revoked', 2);

        $this->assertSame(0, $vendor->tokens()->count());
    }

    public function test_vendor_cannot_revoke_another_vendors_token(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();

        $tokenB = $vendorB->createToken('vendor-mcp', ['vendor:read'], null)->accessToken;

        $this->actingAs($vendorA, 'customer');

        $this->deleteJson('/vendor/mcp/tokens/'.$tokenB->getKey())
            ->assertStatus(404)
            ->assertJsonPath('code', 'token_not_found');

        $this->assertSame(1, $vendorB->tokens()->count());
    }

    public function test_vendor_list_shows_only_their_own_tokens(): void
    {
        [$vendorA] = $this->makeVendor();
        [$vendorB] = $this->makeVendor();

        $this->tokenFor($vendorA, ['vendor:read']);
        $this->tokenFor($vendorB, ['vendor:read', 'vendor:orders']);

        $this->actingAs($vendorA, 'customer');

        $response = $this->getJson('/vendor/mcp')->assertOk();

        $this->assertCount(1, $response->json('data.tokens'));
        $this->assertSame(['vendor:read'], $response->json('data.tokens.0.abilities'));
        $this->assertArrayNotHasKey('token', $response->json('data.tokens.0'));
    }

    public function test_lapsed_subscription_blocks_generation_and_the_api(): void
    {
        [$vendor] = $this->makeVendor();
        $this->enableSubscriptionMode();
        $this->makeSubscription($vendor, ['status' => 'expired']);

        $this->actingAs($vendor, 'customer');

        $this->postJson('/vendor/mcp/tokens', [])
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_subscription_inactive')
            ->assertJsonPath('reason', 'subscription_expired');

        $this->getJson('/vendor/mcp')
            ->assertOk()
            ->assertJsonPath('data.access.allowed', false)
            ->assertJsonPath('data.access.reason', 'subscription_expired');

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee('MCP access')
            ->assertSee('Restricted')
            ->assertDontSee('Connection status');

        $this->assertSame(0, $vendor->tokens()->count());
    }

    public function test_a_customer_who_is_not_a_vendor_gets_403(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($customer, 'customer');

        $this->getJson('/vendor/mcp')
            ->assertStatus(403)
            ->assertJsonPath('code', 'vendor_token_required')
            ->assertJsonPath('reason', 'not_a_vendor');
    }
}
