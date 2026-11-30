<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\McpVendorApi\OAuth\OAuthSettings;
use Botble\McpVendorApi\Services\VendorOAuthClientService;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * The published Vendor MCP guide.
 *
 * Everything it claims is read from the same settings the authorization server
 * serves: the resource URL, the default scope, the opt-in scopes and any ability a
 * consent screen cannot grant. The page therefore cannot drift from what a consent
 * screen can actually grant.
 */
class VendorMcpGuideController extends Controller
{
    public function __construct(
        protected OAuthSettings $settings,
        protected VendorOAuthClientService $clients
    ) {}

    public function __invoke(): View
    {
        $defaultScope = $this->settings->defaultScope();
        $optionalScopes = $this->settings->consentScopes();

        /** @var string[] $abilities */
        $abilities = array_values(array_filter(array_map(
            'strval',
            (array) config('plugins.mcp-vendor-api.general.abilities', [])
        )));

        // The guide renders inside the vendor dashboard layout, whose header prints this.
        page_title()->setTitle('Vendor MCP guide');

        return view('mcp-vendor-api::guide', [
            'guide' => [
                'connector_url' => $this->settings->resource(),
                'issuer' => $this->settings->issuer(),
                'default_scope' => $defaultScope,
                'optional_scopes' => array_values(array_map(
                    fn (string $ability): array => ['ability' => $ability, 'label' => $this->label($ability)],
                    $optionalScopes
                )),
                // Abilities that no consent screen can grant. Empty while every
                // ability is either the default scope or an opt-in scope.
                'blocked_abilities' => array_values(array_diff(
                    $abilities,
                    array_merge([$defaultScope], $optionalScopes)
                )),
                'suggested_redirect_uris' => $this->clients->suggestedRedirectUris(),
                'max_redirect_uris' => $this->clients->maxRedirectUris(),
                'access_token_minutes' => (int) ceil($this->settings->accessTokenTtl() / 60),
                'refresh_token_days' => (int) floor($this->settings->refreshTokenTtl() / 86400),
                'setup_url' => route('mcp-vendor-api.vendor.index'),
            ],
        ]);
    }

    /**
     * Same wording the consent screen uses, so a vendor reads one name per scope.
     */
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
}
