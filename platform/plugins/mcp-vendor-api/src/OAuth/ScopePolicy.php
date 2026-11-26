<?php

namespace Botble\McpVendorApi\OAuth;

/**
 * Decides which abilities an OAuth grant may carry.
 *
 * Consent defaults to `vendor:read`. A vendor may additionally opt in to the
 * product, inventory and order scopes. `vendor:write`, `vendor:payouts` and any
 * unknown ability are dropped even when the client asks for them, and
 * `offline_access` is accepted but never becomes a token ability.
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
     * @param  string[]  $requested
     * @param  string[]  $consented  extra scopes ticked on this consent screen
     * @return string[]
     */
    public function grant(array $requested, array $consented = []): array
    {
        $default = $this->settings->defaultScope();
        $optIn = $this->settings->consentScopes();

        $asked = array_values(array_unique(array_merge($requested, $consented)));

        // Only an explicit opt-in scope can be added; the base read scope is always
        // granted because every endpoint needs it to be useful.
        $granted = array_values(array_intersect($optIn, $asked));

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
