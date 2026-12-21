<?php

namespace Botble\McpAdminApi\Http\Controllers\OAuth;

use Botble\McpAdminApi\OAuth\OAuthSettings;
use Botble\McpAdminApi\OAuth\ScopePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * RFC 9728 protected resource metadata.
 *
 * This is the document a connector fetches after the 401 it gets from
 * `POST /api/v1/admin-mcp/mcp`; it names the admin MCP endpoint as the resource
 * and points at the authorization server that can issue tokens for it.
 */
class ProtectedResourceMetadataController extends Controller
{
    public function __invoke(OAuthSettings $settings, ScopePolicy $scopes): JsonResponse
    {
        return response()->json([
            'resource' => $settings->resource(),
            'authorization_servers' => [$settings->issuer()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => $scopes->metadata(),
            'resource_name' => 'Vendora Admin MCP',
        ], 200, [
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
