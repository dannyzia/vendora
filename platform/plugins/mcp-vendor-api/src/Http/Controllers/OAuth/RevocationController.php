<?php

namespace Botble\McpVendorApi\Http\Controllers\OAuth;

use Botble\McpVendorApi\OAuth\OAuthException;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Botble\McpVendorApi\OAuth\TokenService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * RFC 7009 token revocation.
 *
 * A refresh token revokes its whole family, which cascades to every Sanctum access
 * token the family issued. An access token is deleted directly. An unknown token is
 * a 200, as the RFC requires, because a revocation endpoint must not be a token
 * oracle.
 */
class RevocationController extends Controller
{
    public function __invoke(
        Request $request,
        OAuthStore $store,
        TokenService $tokens
    ): Response {
        $token = (string) $request->input('token', '');

        if ($token === '') {
            throw OAuthException::invalidRequest('token is required.');
        }

        $row = $store->findRefreshToken($token);

        if ($row !== null) {
            $tokens->revokeFamily($row['family_id']);

            return response()->noContent(200, ['Cache-Control' => 'no-store']);
        }

        $accessToken = PersonalAccessToken::findToken($token);

        if ($accessToken !== null) {
            $accessToken->delete();
        }

        return response()->noContent(200, ['Cache-Control' => 'no-store']);
    }
}
