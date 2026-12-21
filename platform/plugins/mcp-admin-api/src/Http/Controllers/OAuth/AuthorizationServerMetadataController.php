<?php

namespace Botble\McpAdminApi\Http\Controllers\OAuth;

use Botble\McpAdminApi\OAuth\OAuthSettings;
use Botble\McpAdminApi\OAuth\ScopePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * RFC 8414 authorization server metadata.
 *
 * The issuer carries the `/admin-mcp` path, so this document is published at
 * `/.well-known/oauth-authorization-server/admin-mcp`. mcp-vendor-api already owns
 * the site-root well-known document on this host, and RFC 8414 path insertion is
 * the standard way to run a second authorization server beside it.
 */
class AuthorizationServerMetadataController extends Controller
{
    public function __invoke(OAuthSettings $settings, ScopePolicy $scopes): JsonResponse
    {
        return response()->json([
            'issuer' => $settings->issuer(),
            'authorization_endpoint' => $settings->authorizeEndpoint(),
            'token_endpoint' => $settings->tokenEndpoint(),
            'registration_endpoint' => $settings->registrationEndpoint(),
            'revocation_endpoint' => $settings->revocationEndpoint(),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            // S256 only: a client that cannot do PKCE is not supported.
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => [
                'none',
                'client_secret_post',
                'client_secret_basic',
            ],
            'scopes_supported' => $scopes->metadata(),
            'response_modes_supported' => ['query'],
        ], 200, [
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
