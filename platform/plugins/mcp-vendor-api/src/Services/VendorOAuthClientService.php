<?php

namespace Botble\McpVendorApi\Services;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\OAuth\OAuthSettings;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Botble\McpVendorApi\OAuth\RedirectUriPolicy;
use InvalidArgumentException;

/**
 * The vendor's side of the OAuth connector flow: pre-registered credentials pinned to
 * one vendor, and the list of live grants they can revoke.
 *
 * A secret is returned exactly once, from rotate(). Nothing here can read it back, and
 * a client id belonging to another vendor is never returned by a scoped query.
 */
class VendorOAuthClientService
{
    public function __construct(
        protected OAuthStore $store,
        protected RedirectUriPolicy $redirects,
        protected OAuthSettings $settings
    ) {}

    /**
     * @return array<int, array{client_id: string, name: string, redirect_uris: string[], has_secret: bool, created_at: string|null, last_used_at: string|null}>
     */
    public function credentials(Vendor $vendor): array
    {
        return array_values(array_map(fn (array $row): array => [
            'client_id' => $row['client_id'],
            'name' => $row['name'],
            'redirect_uris' => $row['redirect_uris'],
            'has_secret' => $row['has_secret'],
            'created_at' => $row['created_at']?->toIso8601String(),
            'last_used_at' => $row['last_used_at']?->toIso8601String(),
        ], $this->store->preregisteredForVendor((int) $vendor->getKey())));
    }

    /**
     * @return array<int, array{family_id: string, client_id: string, client_name: string, scopes: string[], connected_at: string|null, last_used_at: string|null, expires_at: string|null, access_tokens: int}>
     */
    public function connections(Vendor $vendor): array
    {
        return array_values(array_map(fn (array $row): array => [
            'family_id' => $row['family_id'],
            'client_id' => $row['client_id'],
            'client_name' => $row['client_name'],
            'scopes' => $row['scopes'],
            'connected_at' => $row['connected_at']?->toIso8601String(),
            'last_used_at' => $row['last_used_at']?->toIso8601String(),
            'expires_at' => $row['expires_at']?->toIso8601String(),
            'access_tokens' => $row['access_tokens'],
        ], $this->store->connectionsForVendor((int) $vendor->getKey())));
    }

    public function revokeConnection(Vendor $vendor, string $familyId): bool
    {
        return $this->store->revokeConnection((int) $vendor->getKey(), $familyId);
    }

    /**
     * Concrete https callbacks a vendor can copy into a connector's registration UI.
     *
     * @return string[]
     */
    public function suggestedRedirectUris(): array
    {
        return array_values(array_filter(
            $this->settings->redirectPatterns(),
            static fn (string $pattern): bool => str_starts_with($pattern, 'https://')
                && ! str_contains($pattern, '*')
        ));
    }

    public function maxRedirectUris(): int
    {
        return $this->settings->maxRedirectUris();
    }

    /**
     * Replace this vendor's connector credentials. The previous client id stops
     * authorizing and every grant it held is revoked, so rotation is a full cutover.
     *
     * @param  array<int, mixed>  $redirectUris
     * @return array{client_id: string, client_secret: string, name: string, redirect_uris: string[]}
     *
     * @throws InvalidArgumentException
     */
    public function rotate(Vendor $vendor, array $redirectUris, ?string $name = null): array
    {
        $uris = $this->normalise($redirectUris);

        if ($uris === []) {
            throw new InvalidArgumentException('Add at least one redirect URI.');
        }

        $max = $this->maxRedirectUris();

        if (count($uris) > $max) {
            throw new InvalidArgumentException(sprintf('At most %d redirect URIs can be registered.', $max));
        }

        foreach ($uris as $uri) {
            if (! $this->redirects->allows($uri)) {
                throw new InvalidArgumentException(sprintf(
                    'The redirect URI "%s" is not allowed. Use one of the URIs listed on this page.',
                    $uri
                ));
            }
        }

        $vendorId = (int) $vendor->getKey();

        // Retire the old credentials and everything they authorized before minting.
        foreach ($this->credentials($vendor) as $existing) {
            $this->store->revokeGrantsForClient($existing['client_id']);
        }

        $this->store->deletePreregisteredForVendor($vendorId);

        $clientId = $this->store->newClientId();
        $secret = $this->store->newSecret();
        $name = trim((string) ($name ?? ''));

        $this->store->preregister(
            $vendorId,
            $clientId,
            $uris,
            $secret,
            mb_substr($name === '' ? 'Vendor MCP client' : $name, 0, 120)
        );

        return [
            'client_id' => $clientId,
            'client_secret' => $secret,
            'name' => $name === '' ? 'Vendor MCP client' : $name,
            'redirect_uris' => $uris,
        ];
    }

    /**
     * @param  array<int, mixed>  $redirectUris
     * @return string[]
     */
    protected function normalise(array $redirectUris): array
    {
        $uris = array_values(array_unique(array_filter(array_map(
            static fn (mixed $uri): string => trim((string) $uri),
            $redirectUris
        ))));

        return $uris;
    }
}
