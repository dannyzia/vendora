<?php

namespace Botble\McpVendorApi\Http\Controllers\OAuth;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\OAuth\OAuthException;
use Botble\McpVendorApi\OAuth\OAuthSettings;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Botble\McpVendorApi\OAuth\Pkce;
use Botble\McpVendorApi\OAuth\RedirectUriPolicy;
use Botble\McpVendorApi\OAuth\ScopePolicy;
use Botble\McpVendorApi\Services\VendorAccessPolicy;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The consent screen and the code it issues.
 *
 * The vendor is always the authenticated customer session, never a parameter, and
 * a pre-registered client is pinned to the vendor that owns it. Errors raised after
 * the redirect URI has been validated are sent back to the client, as RFC 6749
 * requires; everything earlier is a local 400 so an attacker cannot use the error
 * response to redirect a browser somewhere else.
 */
class AuthorizationController extends Controller
{
    public function __construct(
        protected OAuthSettings $settings,
        protected OAuthStore $store,
        protected RedirectUriPolicy $redirects,
        protected ScopePolicy $scopes,
        protected VendorAccessPolicy $policy
    ) {}

    public function show(Request $request): Response
    {
        try {
            return response()->view('mcp-vendor-api::oauth.consent', $this->context($request));
        } catch (OAuthException $exception) {
            return $this->renderError($exception);
        }
    }

    public function consent(Request $request): Response
    {
        try {
            $context = $this->context($request);
        } catch (OAuthException $exception) {
            return $this->renderError($exception);
        }

        if ($request->input('decision') !== 'approve') {
            return $this->redirectWith($context['redirect_uri'], [
                'error' => 'access_denied',
                'error_description' => 'The vendor declined the authorization request.',
                'state' => $context['state'],
            ]);
        }

        $vendor = $this->vendor();

        /** @var string[] $consented */
        $consented = array_values(array_intersect(
            (array) $request->input('scopes', []),
            $this->settings->consentScopes()
        ));

        $granted = $this->scopes->grant($consented);

        if ($context['client']['source'] === 'dynamic') {
            $this->store->bindClientToVendor($context['client']['client_id'], (int) $vendor->getKey());
        }

        $this->store->touchClient($context['client']['client_id']);

        $code = $this->store->createCode([
            'vendor_id' => (int) $vendor->getKey(),
            'client_id' => $context['client']['client_id'],
            'family_id' => $this->store->newFamilyId(),
            'redirect_uri' => $context['redirect_uri'],
            'scope' => implode(' ', $granted),
            'code_challenge' => $context['code_challenge'],
            'resource' => $context['resource'],
            'ttl' => $this->settings->codeTtl(),
        ]);

        return $this->redirectWith($context['redirect_uri'], [
            'code' => $code,
            'state' => $context['state'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function context(Request $request): array
    {
        $vendor = $this->vendor();

        $clientId = trim((string) $request->input('client_id', ''));

        if ($clientId === '') {
            throw OAuthException::invalidRequest('client_id is required.');
        }

        $client = $this->store->findClient($clientId);

        if ($client === null) {
            throw OAuthException::invalidClient('Unknown client.');
        }

        $state = (string) $request->input('state', '');
        $redirectUri = trim((string) $request->input('redirect_uri', ''));

        if ($redirectUri === '' || ! in_array($redirectUri, $client['redirect_uris'], true)) {
            throw OAuthException::invalidRequest(
                'redirect_uri is missing or was not registered for this client.'
            );
        }

        if (! $this->redirects->allows($redirectUri)) {
            throw OAuthException::invalidRequest('redirect_uri is not on this server\'s allowlist.');
        }

        // From here on the redirect target is trusted, so protocol errors belong to
        // the client rather than to the browser.
        if ($client['vendor_id'] !== null && (int) $client['vendor_id'] !== (int) $vendor->getKey()) {
            throw OAuthException::accessDenied('This client is not registered for this vendor account.')
                ->withRedirect($redirectUri, $state);
        }

        $decision = $this->policy->evaluate($vendor);

        if (! $decision['allowed']) {
            throw OAuthException::accessDenied((string) $decision['message'])
                ->withRedirect($redirectUri, $state);
        }

        if ((string) $request->input('response_type', '') !== 'code') {
            throw (new OAuthException('unsupported_response_type', 'Only response_type=code is supported.'))
                ->withRedirect($redirectUri, $state);
        }

        if ((string) $request->input('code_challenge_method', 'S256') !== 'S256') {
            throw OAuthException::invalidRequest('code_challenge_method must be S256.')
                ->withRedirect($redirectUri, $state);
        }

        $challenge = trim((string) $request->input('code_challenge', ''));

        if (! Pkce::isValidChallenge($challenge)) {
            throw OAuthException::invalidRequest('A PKCE code_challenge is required.')
                ->withRedirect($redirectUri, $state);
        }

        $resource = $request->input('resource');
        $resource = is_string($resource) && $resource !== '' ? $resource : null;

        if ($resource !== null && $resource !== $this->settings->resource()) {
            throw (new OAuthException('invalid_target', 'The requested resource is not this MCP server.'))
                ->withRedirect($redirectUri, $state);
        }

        $requested = $this->scopes->parse((string) $request->input('scope', ''));

        return [
            'client' => $client,
            'vendor' => [
                'name' => (string) $vendor->name,
                'email' => (string) $vendor->email,
            ],
            'store' => $vendor->store ? (string) $vendor->store->name : null,
            'redirect_uri' => $redirectUri,
            'redirect_host' => $this->redirects->hostLabel($redirectUri),
            'state' => $state,
            'resource' => $resource,
            'code_challenge' => $challenge,
            'requested_scopes' => $requested,
            'granted_scopes' => $this->scopes->grant(),
            'optional_scopes' => array_values(array_map(
                fn (string $ability): array => ['ability' => $ability, 'label' => $this->label($ability)],
                $this->settings->consentScopes()
            )),
            'action' => url('/oauth/authorize'),
        ];
    }

    protected function vendor(): Vendor
    {
        $customer = Auth::guard('customer')->user();

        $vendor = $customer instanceof Vendor
            ? $customer
            : ($customer ? Vendor::query()->find($customer->getKey()) : null);

        if (! $vendor instanceof Vendor) {
            throw OAuthException::accessDenied('An active marketplace vendor account is required.')
                ->withRedirect(null);
        }

        return $vendor;
    }

    protected function label(string $ability): string
    {
        return match ($ability) {
            'vendor:products' => 'Read and edit products',
            'vendor:inventory' => 'Update stock levels',
            'vendor:orders' => 'Read orders and manage them: shipments, cancellations, returns, delivery address and cash-on-delivery confirmation',
            'vendor:write' => 'Change anything in your store and request withdrawals',
            'vendor:payouts' => 'Read revenue and withdrawals, and request payouts',
            default => $ability,
        };
    }

    protected function renderError(OAuthException $exception): Response
    {
        if ($exception->redirectUri !== null) {
            return $this->redirectWith($exception->redirectUri, array_filter([
                'error' => $exception->error,
                'error_description' => $exception->description(),
                'state' => $exception->state,
            ], static fn (string $value): bool => $value !== ''));
        }

        return $exception->response();
    }

    /**
     * @param  array<string, string>  $params
     */
    protected function redirectWith(string $uri, array $params): RedirectResponse
    {
        $params = array_filter($params, static fn (string $value): bool => $value !== '');

        if ($params === []) {
            return redirect()->away($uri);
        }

        $separator = str_contains($uri, '?') ? '&' : '?';

        return redirect()->away($uri.$separator.http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }
}
