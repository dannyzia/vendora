<?php

namespace Botble\McpVendorApi\OAuth;

/**
 * Decides which abilities an OAuth grant may carry.
 *
 * Consent defaults to `vendor:read`. Every other known ability — products,
 * inventory, orders, the base write and payouts — is granted only when the vendor
 * ticks it on the consent screen; an ability the client asks for but the vendor
 * does not tick is dropped, as is any unknown ability. `offline_access` is
 * accepted but never becomes a token ability.
 */
class ScopePolicy
{
    public function __construct(protected OAuthSettings $settings) {}

    /**
     * @return string[]
     */
    public function parse(?string $scope): array
    {
        if ($scope === null) {
            return [];
        }

        return array_values(array_unique(array_filter(
            preg_split('/\s+/', trim($scope)) ?: []
        )));
    }

    /**
     * @param  string[]  $consented  scopes the vendor ticked on this consent screen
     * @return string[]
     */
    public function grant(array $consented = []): array
    {
        $default = $this->settings->defaultScope();
        $optIn = $this->settings->consentScopes();

        // Only what the vendor ticks can be added. A scope the client asks for but
        // the vendor leaves unticked is dropped, so a client cannot widen its own
        // access by requesting more than the consent screen offers. The base read
        // scope is always granted because every endpoint needs it to be useful.
        $granted = array_values(array_intersect($optIn, array_values(array_unique($consented))));

        array_unshift($granted, $default);

        return array_values(array_unique(array_filter(
            $granted,
            fn (string $ability): bool => $ability === $default || in_array($ability, $optIn, true)
        )));
    }

    public function metadata(): array
    {
        return $this->settings->metadataScopes();
    }

    /**
     * @param  string[]  $abilities
     */
    public function toHeader(array $abilities): string
    {
        return implode(' ', array_values(array_unique($abilities)));
    }
}
