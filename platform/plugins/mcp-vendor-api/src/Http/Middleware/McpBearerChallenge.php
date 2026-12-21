<?php

namespace Botble\McpVendorApi\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The MCP challenge an OAuth connector needs.
 *
 * A remote MCP client probes the endpoint before it knows anything about auth. A
 * bare 401 is not enough: the response has to carry `WWW-Authenticate` with the
 * protected-resource metadata URL, which is what tells Claude, ChatGPT or Gemini
 * which authorization server to use. Without this header the client reports
 * "could not connect" and no sign-in is ever offered.
 */
class McpBearerChallenge
{
    public const METADATA_PATH = '/.well-known/oauth-protected-resource/api/v1/vendor-mcp';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null) {
            return $this->challenge();
        }

        return $next($request);
    }

    public static function challenge(): JsonResponse
    {
        return response()->json([
            'message' => 'An OAuth access token is required.',
            'code' => 'access_token_required',
            'resource_metadata' => url(self::METADATA_PATH),
        ], 401, [
            'WWW-Authenticate' => sprintf('Bearer resource_metadata="%s"', url(self::METADATA_PATH)),
            'Cache-Control' => 'no-store',
        ]);
    }
}
