<?php

namespace Botble\McpAdminApi\Http\Controllers\OAuth;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\OAuth\OAuthException;
use Botble\McpAdminApi\OAuth\OAuthSettings;
use Botble\McpAdminApi\OAuth\OAuthStore;
use Botble\McpAdminApi\OAuth\Pkce;
use Botble\McpAdminApi\OAuth\ScopePolicy;
use Botble\McpAdminApi\OAuth\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The token endpoint: authorization_code and refresh_token grants.
 *
 * PKCE S256 is mandatory, a code is single use, and a refresh token is rotated on
 * every use. Presenting a refresh token that was already rotated revokes the whole
 * family, access tokens included.
 */
class TokenController extends Controller
{
    public function __construct(
        protected OAuthSettings $settings,
        protected OAuthStore $store,
        protected ScopePolicy $scopes,
        protected TokenService $tokens
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $client = $this->authenticate($request);

            $grantType = (string) $request->input('grant_type', '');

            $payload = match ($grantType) {
                'authorization_code' => $this->authorizationCode($request, $client),
                'refresh_token' => $this->refreshToken($request, $client),
                default => throw OAuthException::unsupportedGrantType(
                    'grant_type must be authorization_code or refresh_token.'
                ),
            };
        } catch (OAuthException $exception) {
            return $exception->response();
        }

        return response()->json($payload, 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * @param  array<string, mixed>  $client
     * @return array<string, mixed>
     */
    protected function authorizationCode(Request $request, array $client): array
    {
        $code = (string) $request->input('code', '');
        $redirectUri = (string) $request->input('redirect_uri', '');
        $verifier = (string) $request->input('code_verifier', '');

        $row = $this->store->findCode($code);

        if ($row === null) {
            throw OAuthException::invalidGrant('Unknown or expired authorization code.');
        }

        if ($row['client_id'] !== $client['client_id']) {
            throw OAuthException::invalidGrant('The authorization code was issued to another client.');
        }

        if ($row['redirect_uri'] !== $redirectUri) {
            throw OAuthException::invalidGrant('redirect_uri does not match the authorization request.');
        }

        if ($row['consumed_at'] !== null) {
            // A replayed code means the code leaked: kill everything it produced.
            $this->store->revokeFamily($row['family_id']);

            throw OAuthException::invalidGrant('The authorization code was already used.');
        }

        if ($row['expires_at']->isPast()) {
            throw OAuthException::invalidGrant('The authorization code expired.');
        }

        if (! Pkce::verify($verifier, $row['code_challenge'])) {
            throw OAuthException::invalidGrant('PKCE verification failed.');
        }

        if (! $this->store->consumeCode($row['id'])) {
            $this->store->revokeFamily($row['family_id']);

            throw OAuthException::invalidGrant('The authorization code was already used.');
        }

        $user = User::query()->find($row['user_id']);

        if (! $user instanceof User) {
            throw OAuthException::invalidGrant('The administrator account for this grant no longer exists.');
        }

        return $this->tokens->issue(
            $user,
            $client['client_id'],
            $this->scopes->parse($row['scope']),
            $row['family_id'],
            $row['resource']
        );
    }

    /**
     * @param  array<string, mixed>  $client
     * @return array<string, mixed>
     */
    protected function refreshToken(Request $request, array $client): array
    {
        $plain = (string) $request->input('refresh_token', '');
        $row = $this->store->findRefreshToken($plain);

        if ($row === null) {
            throw OAuthException::invalidGrant('Unknown refresh token.');
        }

        if ($row['client_id'] !== $client['client_id']) {
            throw OAuthException::invalidGrant('The refresh token was issued to another client.');
        }

        if ($row['revoked_at'] !== null) {
            throw OAuthException::invalidGrant('The refresh token family was revoked.');
        }

        if ($row['consumed_at'] !== null) {
            $this->store->revokeFamily($row['family_id']);

            throw OAuthException::invalidGrant(
                'This refresh token was already rotated; the whole token family was revoked.'
            );
        }

        if ($row['expires_at'] !== null && $row['expires_at']->isPast()) {
            throw OAuthException::invalidGrant('The refresh token expired.');
        }

        if (! $this->store->consumeRefreshToken($row['id'])) {
            $this->store->revokeFamily($row['family_id']);

            throw OAuthException::invalidGrant('This refresh token was already rotated.');
        }

        $user = User::query()->find($row['user_id']);

        if (! $user instanceof User) {
            throw OAuthException::invalidGrant('The administrator account for this grant no longer exists.');
        }

        return $this->tokens->issue(
            $user,
            $client['client_id'],
            $this->scopes->parse($row['scope']),
            $row['family_id']
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function authenticate(Request $request): array
    {
        $clientId = trim((string) $request->input('client_id', ''));
        $secret = $request->input('client_secret');
        $secret = is_string($secret) ? $secret : null;
        $method = 'none';

        $header = (string) $request->header('Authorization', '');

        if (stripos($header, 'Basic ') === 0) {
            $decoded = base64_decode(substr($header, 6), true);

            if ($decoded === false || ! str_contains($decoded, ':')) {
                throw OAuthException::invalidClient('Malformed basic authentication header.');
            }

            [$basicId, $basicSecret] = explode(':', $decoded, 2);

            $clientId = urldecode($basicId);
            $secret = urldecode($basicSecret);
            $method = 'client_secret_basic';
        } elseif ($secret !== null) {
            $method = 'client_secret_post';
        }

        if ($clientId === '') {
            throw OAuthException::invalidRequest('client_id is required.');
        }

        return $this->store->authenticateClient($clientId, $secret, $method);
    }
}
