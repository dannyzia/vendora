<?php

namespace Botble\McpAdminApi\Http\Controllers\OAuth;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\OAuth\OAuthException;
use Botble\McpAdminApi\OAuth\OAuthSettings;
use Botble\McpAdminApi\OAuth\OAuthStore;
use Botble\McpAdminApi\OAuth\Pkce;
use Botble\McpAdminApi\OAuth\RedirectUriPolicy;
use Botble\McpAdminApi\OAuth\ScopePolicy;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The consent screen and the code it issues.
 *
 * The administrator is always the signed-in admin session, never a parameter, and
 * only a super admin may approve a client: the scopes on offer include
 * `mcp:system`, which reaches plugins, users, roles, backups and maintenance mode.
 *
 * Errors raised after the redirect URI has been validated are sent back to the
 * client, as RFC 6749 requires; everything earlier is a local error page so an
 * attacker cannot use the error response to redirect a browser somewhere else.
 */
class AuthorizationController extends Controller
{
    public function __construct(
        protected OAuthSettings $settings,
        protected OAuthStore $store,
        protected RedirectUriPolicy $redirects,
        protected ScopePolicy $scopes
    ) {}

    public function show(Request $request): Response
    {
        if ($this->admin() === null) {
            return $this->loginRedirect();
        }

        try {
            return response()->view('mcp-admin-api::oauth.consent', $this->context($request));
        } catch (OAuthException $exception) {
            return $this->renderError($exception);
        }
    }

    public function consent(Request $request): Response
    {
        $admin = $this->admin();

        if ($admin === null) {
            return $this->loginRedirect();
        }

        try {
            $context = $this->context($request);
        } catch (OAuthException $exception) {
            return $this->renderError($exception);
        }

        if ($request->input('decision') !== 'approve') {
            return $this->redirectWith($context['redirect_uri'], [
                'error' => 'access_denied',
                'error_description' => 'The administrator declined the authorization request.',
                'state' => $context['state'],
            ]);
        }

        /** @var array<int, string> $consented */
        $consented = array_values(array_intersect(
            (array) $request->input('scopes', []),
            $this->settings->consentScopes()
        ));

        $granted = $this->scopes->grant($consented);

        $this->store->bindClientToUser($context['client']['client_id'], (int) $admin->getKey());
        $this->store->touchClient($context['client']['client_id']);

        $code = $this->store->createCode([
            'user_id' => (int) $admin->getKey(),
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
        $admin = $this->admin();

        if ($admin === null) {
            throw OAuthException::accessDenied('A signed-in super admin is required.');
        }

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
        if ($client['user_id'] !== null && (int) $client['user_id'] !== (int) $admin->getKey()) {
            throw OAuthException::accessDenied('This client is registered to a different admin account.')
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

        return [
            'client' => $client,
            'admin' => [
                'name' => trim((string) $admin->first_name.' '.(string) $admin->last_name) ?: (string) $admin->username,
                'email' => (string) $admin->email,
            ],
            'redirect_uri' => $redirectUri,
            'redirect_host' => $this->redirects->hostLabel($redirectUri),
            'state' => $state,
            'resource' => $resource,
            'code_challenge' => $challenge,
            'requested_scopes' => $this->scopes->parse((string) $request->input('scope', '')),
            'optional_scopes' => array_values(array_map(
                fn (string $ability): array => ['ability' => $ability, 'label' => $this->label($ability)],
                $this->settings->consentScopes()
            )),
            'action' => url('/admin-mcp/oauth/authorize'),
        ];
    }

    /**
     * The signed-in administrator, or null when nobody (or a customer) is signed in.
     *
     * Only a super admin may approve: the admin MCP surface includes users, roles,
     * plugins and maintenance mode, so consent is an owner-level action.
     */
    protected function admin(): ?User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        return $user->isSuperUser() ? $user : null;
    }

    protected function loginRedirect(): RedirectResponse
    {
        $target = Route::has('access.login')
            ? route('access.login')
            : url('/'.trim((string) config('core.base.general.admin_dir', 'admin'), '/').'/login');

        return redirect()->guest($target);
    }

    protected function label(string $ability): string
    {
        return match ($ability) {
            'mcp:write' => 'Create and change content: products, orders, stores, tax and shipping, settings',
            'mcp:delete' => 'Delete content, including products, customers, invoices and stores',
            'mcp:system' => 'Platform administration: users, roles, plugins, backups, maintenance mode and system settings',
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
