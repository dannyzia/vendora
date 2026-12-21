<?php

namespace Botble\McpAdminApi\Http\Controllers\OAuth;

use Botble\McpAdminApi\OAuth\OAuthException;
use Botble\McpAdminApi\OAuth\OAuthSettings;
use Botble\McpAdminApi\OAuth\OAuthStore;
use Botble\McpAdminApi\OAuth\RedirectUriPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * RFC 7591 dynamic client registration.
 *
 * A redirect URI is only accepted when it matches the configured allowlist, so an
 * anonymous caller cannot register a client that exfiltrates a code to an
 * arbitrary host. Registration alone grants nothing: the client still has to be
 * approved by a signed-in administrator on the consent screen.
 */
class ClientRegistrationController extends Controller
{
    public function __invoke(
        Request $request,
        OAuthSettings $settings,
        RedirectUriPolicy $redirects,
        OAuthStore $store
    ): JsonResponse {
        if (! $settings->registrationEnabled()) {
            throw new OAuthException('invalid_request', 'Dynamic client registration is disabled.', 403);
        }

        $payload = $request->json()->all();

        if ($payload === []) {
            throw OAuthException::invalidRequest('A JSON body is required.');
        }

        $redirectUris = $payload['redirect_uris'] ?? null;

        if (! is_array($redirectUris) || $redirectUris === []) {
            throw new OAuthException('invalid_redirect_uri', 'At least one redirect_uri is required.');
        }

        $redirectUris = array_values(array_unique(array_filter(array_map(
            static fn (mixed $uri): string => is_string($uri) ? trim($uri) : '',
            $redirectUris
        ))));

        if ($redirectUris === [] || count($redirectUris) > $settings->maxRedirectUris()) {
            throw new OAuthException(
                'invalid_redirect_uri',
                sprintf('Between 1 and %d redirect URIs are allowed.', $settings->maxRedirectUris())
            );
        }

        foreach ($redirectUris as $uri) {
            if (! $redirects->allows($uri)) {
                throw new OAuthException(
                    'invalid_redirect_uri',
                    'The redirect URI is not on this authorization server\'s allowlist.'
                );
            }
        }

        $method = (string) ($payload['token_endpoint_auth_method'] ?? 'none');

        if (! in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            throw OAuthException::invalidRequest('Unsupported token_endpoint_auth_method.');
        }

        $ip = (string) ($request->ip() ?? '0.0.0.0');

        if ($store->countClientsFromIp($ip) >= $settings->maxClientsPerIp()) {
            throw new OAuthException(
                'invalid_client_metadata',
                'Too many clients were registered from this address. Reuse an existing registration or try again later.',
                429
            );
        }

        $clientId = $store->newClientId();
        $secret = $method === 'none' ? null : $store->newSecret();

        $client = $store->createClient([
            'client_id' => $clientId,
            'name' => mb_substr(trim((string) ($payload['client_name'] ?? 'MCP client')), 0, 120),
            'redirect_uris' => $redirectUris,
            'token_endpoint_auth_method' => $method,
            'client_secret' => $secret,
            'ip_address' => $ip,
        ]);

        $response = [
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'client_name' => $client['name'] ?? 'MCP client',
            'redirect_uris' => $redirectUris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $method,
        ];

        if ($secret !== null) {
            $response['client_secret'] = $secret;
            $response['client_secret_expires_at'] = 0;
        }

        return response()->json($response, 201, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
