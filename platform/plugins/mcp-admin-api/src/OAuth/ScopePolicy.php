<?php

namespace Botble\McpAdminApi\OAuth;

/**
 * Decides which abilities an OAuth grant may carry.
 *
 * Consent always includes `mcp:read`. `mcp:write`, `mcp:delete` and `mcp:system`
 * are granted only when the administrator ticks them, and an ability the client
 * asks for but the administrator does not tick is dropped. `offline_access` is
 * accepted but never becomes a token ability.
 */
class ScopePolicy
{
    public function __construct(protected OAuthSettings $settings) {}

    /**
     * @return array<int, string>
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
     * @param  array<int, string>  $consented  scopes the administrator ticked
     * @return array<int, string>
     */
    public function grant(array $consented = []): array
    {
        $default = $this->settings->defaultScope();
        $optIn = $this->settings->consentScopes();

        $granted = array_values(array_intersect($optIn, array_values(array_unique($consented))));

        array_unshift($granted, $default);

        return array_values(array_unique(array_filter(
            $granted,
            fn (string $ability): bool => $ability === $default || in_array($ability, $optIn, true)
        )));
    }

    /**
     * @return array<int, string>
     */
    public function metadata(): array
    {
        return $this->settings->metadataScopes();
    }
}
