<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Models\Vendor;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\OAuth\OAuthSettings;
use Botble\McpVendorApi\Services\VendorAccessPolicy;
use Botble\McpVendorApi\Services\VendorMcpTokenService;
use Botble\McpVendorApi\Services\VendorOAuthClientService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;

/**
 * Vendor-facing MCP setup and token management. Reached from the vendor's own browser
 * session, never from an admin route and never with another vendor's id: the vendor is
 * always the authenticated customer.
 *
 * A plaintext token is returned exactly once, in the response that mints it.
 */
class VendorMcpTokenController extends Controller
{
    public function __construct(
        protected VendorMcpTokenService $tokens,
        protected VendorAccessPolicy $policy,
        protected VendorOAuthClientService $clients,
        protected OAuthSettings $oauth
    ) {}

    public function index(Request $request)
    {
        $vendor = $this->authenticatedVendor();

        if (! $vendor) {
            return $this->denyNotAVendor($request);
        }

        $payload = $this->payload($vendor);

        if ($request->expectsJson()) {
            return response()->json(['data' => $payload]);
        }

        // The page renders inside the vendor dashboard layout, whose header prints this.
        page_title()->setTitle('MCP');

        return view('mcp-vendor-api::tokens', ['payload' => $payload]);
    }

    /**
     * Generate a token. Any earlier token with the same name is revoked first, so the
     * vendor always ends up with exactly one working credential and a rotation cannot
     * silently leave the old one alive.
     */
    public function store(Request $request)
    {
        $vendor = $this->authenticatedVendor();

        if (! $vendor) {
            return $this->denyNotAVendor($request);
        }

        $decision = $this->policy->evaluate($vendor);

        if (! $decision['allowed']) {
            return $this->denyPolicy($request, $decision);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string'],
            'expires_in_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);

        try {
            $newToken = $this->tokens->rotate(
                $vendor,
                isset($data['abilities']) ? (array) $data['abilities'] : null,
                $data['name'] ?? null,
                isset($data['expires_in_days']) ? (int) $data['expires_in_days'] : null
            );
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'code' => 'invalid_abilities',
                    'allowed_abilities' => $this->tokens->allowedAbilities(),
                ], 422);
            }

            return back()->with('error_msg', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->payload($vendor, $newToken),
                'warning' => 'This plaintext token is shown once and cannot be retrieved again.',
            ], 201);
        }

        return redirect()
            ->route('mcp-vendor-api.vendor.index')
            ->with('mcp_plain_token', $newToken->plainTextToken)
            ->with('status', 'A new MCP token was generated. Copy it now; it will not be shown again.');
    }

    /**
     * Generate or rotate the vendor's connector credentials. The secret is flashed to
     * the page once and is never stored in plaintext or readable again.
     */
    public function storeClient(Request $request)
    {
        $vendor = $this->authenticatedVendor();

        if (! $vendor) {
            return $this->denyNotAVendor($request);
        }

        $decision = $this->policy->evaluate($vendor);

        if (! $decision['allowed']) {
            return $this->denyPolicy($request, $decision);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:'.$this->clients->maxRedirectUris()],
            'redirect_uris.*' => ['string', 'max:2048'],
        ]);

        try {
            $credentials = $this->clients->rotate(
                $vendor,
                (array) $data['redirect_uris'],
                $data['name'] ?? null
            );
        } catch (InvalidArgumentException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'code' => 'invalid_redirect_uri',
                    'allowed_redirect_uris' => $this->clients->suggestedRedirectUris(),
                ], 422);
            }

            return back()
                ->withInput()
                ->with('error_msg', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'client' => $credentials,
                    'credentials' => $this->clients->credentials($vendor),
                ],
                'warning' => 'This client secret is shown once and cannot be retrieved again.',
            ], 201);
        }

        return redirect()
            ->route('mcp-vendor-api.vendor.index')
            ->with('mcp_client_credentials', $credentials)
            ->with('status', 'New connector credentials generated. Copy the client secret now; it will not be shown again.');
    }

    /**
     * Revoke one connected app: its refresh family and the access token it minted.
     */
    public function destroyConnection(Request $request, string $family)
    {
        $vendor = $this->authenticatedVendor();

        if (! $vendor) {
            return $this->denyNotAVendor($request);
        }

        if (! $this->clients->revokeConnection($vendor, $family)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'That connected app no longer exists for this vendor.',
                    'code' => 'connection_not_found',
                ], 404);
            }

            return back()->with('error_msg', 'That connected app no longer exists.');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'revoked' => true,
                    'family_id' => $family,
                    'connections' => $this->clients->connections($vendor),
                ],
            ]);
        }

        return redirect()
            ->route('mcp-vendor-api.vendor.index')
            ->with('status', 'The connected app was revoked. Its refresh token and access token are dead.');
    }

    public function destroy(Request $request, int $token)
    {
        $vendor = $this->authenticatedVendor();

        if (! $vendor) {
            return $this->denyNotAVendor($request);
        }

        if (! $this->tokens->revokeToken($vendor, $token)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => sprintf('No MCP token with id %d for this vendor.', $token),
                    'code' => 'token_not_found',
                ], 404);
            }

            return back()->with('error_msg', 'That token no longer exists.');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'revoked' => true,
                    'id' => $token,
                    'tokens' => $this->tokens->tokens($vendor)->all(),
                ],
            ]);
        }

        return redirect()
            ->route('mcp-vendor-api.vendor.index')
            ->with('status', 'The MCP token was revoked.');
    }

    public function destroyAll(Request $request)
    {
        $vendor = $this->authenticatedVendor();

        if (! $vendor) {
            return $this->denyNotAVendor($request);
        }

        $revoked = $this->tokens->revokeAll($vendor);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'revoked' => $revoked,
                    'tokens' => [],
                ],
            ]);
        }

        return redirect()
            ->route('mcp-vendor-api.vendor.index')
            ->with('status', sprintf('Revoked %d MCP token(s).', $revoked));
    }

    protected function authenticatedVendor(): ?Vendor
    {
        $customer = Auth::guard('customer')->user();

        if (! $customer) {
            return null;
        }

        return $customer instanceof Vendor
            ? $customer
            : Vendor::query()->find($customer->getKey());
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(Vendor $vendor, ?NewAccessToken $newToken = null): array
    {
        $decision = $this->policy->evaluate($vendor);
        $store = $vendor->store;
        $subscription = $decision['subscription'];

        $endpoint = url('/api/v1/vendor-mcp');

        $payload = [
            'setup' => [
                'endpoint' => $endpoint,
                'server' => 'vendora-vendor-mcp',
                'env' => [
                    'VENDORA_VENDOR_API_URL' => $endpoint,
                    'VENDORA_VENDOR_API_TOKEN' => $newToken
                        ? $newToken->plainTextToken
                        : '[generate a token to fill this]',
                ],
                'allowed_abilities' => $this->tokens->allowedAbilities(),
                'default_abilities' => $this->tokens->defaultAbilities(),
            ],
            'access' => [
                'allowed' => $decision['allowed'],
                'code' => $decision['code'],
                'reason' => $decision['reason'],
                'message' => $decision['message'],
            ],
            'vendor' => [
                'id' => (int) $vendor->getKey(),
                'name' => (string) $vendor->name,
                'email' => $vendor->email,
            ],
            'store' => $store ? [
                'id' => (int) $store->getKey(),
                'name' => (string) $store->name,
                'status' => $store->status?->getValue(),
            ] : null,
            'subscription' => [
                'state' => $decision['subscription_state'],
                'ends_at' => $subscription instanceof VendorSubscription
                    ? $subscription->ends_at?->toIso8601String()
                    : null,
                'plan' => $subscription?->planName(),
            ],
            'connector' => [
                'url' => $this->oauth->resource(),
                'warning' => 'AI assistants may show a standard warning for a custom or unpublished connector. That is expected: this connector is hosted by this marketplace, not by the assistant vendor.',
                'steps' => [
                    'Copy the connector URL below.',
                    'In your AI assistant, choose to add a custom connector and paste the URL.',
                    'Sign in to this store when your assistant opens the approval screen, and approve the access it asks for.',
                    'If your assistant asks for a Client ID and Client secret instead, use the section below.',
                ],
            ],
            'client' => [
                'credentials' => $this->clients->credentials($vendor),
                'suggested_redirect_uris' => $this->clients->suggestedRedirectUris(),
                'max_redirect_uris' => $this->clients->maxRedirectUris(),
            ],
            'connections' => $this->clients->connections($vendor),
            'tokens' => $this->tokens->tokens($vendor)->all(),
        ];

        if ($newToken) {
            $payload['token'] = [
                'id' => (int) $newToken->accessToken->getKey(),
                'name' => (string) $newToken->accessToken->name,
                'abilities' => array_values((array) $newToken->accessToken->abilities),
                'expires_at' => $newToken->accessToken->expires_at?->toIso8601String(),
                'plain_text' => $newToken->plainTextToken,
            ];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $decision
     */
    protected function denyPolicy(Request $request, array $decision)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $decision['message'],
                'code' => $decision['code'],
                'reason' => $decision['reason'],
            ], 403);
        }

        return back()->with('error_msg', (string) $decision['message']);
    }

    protected function denyNotAVendor(Request $request)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'This area is only available to marketplace vendors.',
                'code' => 'vendor_token_required',
                'reason' => 'not_a_vendor',
            ], 403);
        }

        abort(403);
    }
}
