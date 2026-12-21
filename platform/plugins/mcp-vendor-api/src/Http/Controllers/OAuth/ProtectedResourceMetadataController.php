<?php

namespace Botble\McpVendorApi\Http\Controllers\OAuth;

use Botble\McpVendorApi\OAuth\OAuthSettings;
use Botble\McpVendorApi\OAuth\ScopePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * RFC 9728 protected resource metadata for the Vendor MCP endpoint.
 *
 * This is the document a connector fetches after the 401 it gets from
 * `POST /api/v1/vendor-mcp`; it names the vendor MCP endpoint as the resource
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
            'resource_name' => 'Vendora Vendor MCP',
        ], 200, [
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
