<?php

namespace Botble\McpVendorApi\OAuth;

/**
 * Reads the plugin's `oauth` config block once per call and normalises it.
 *
 * Every default keeps the plugin usable without any new environment variable:
 * the canonical resource is this installation's own vendor API URL and the
 * issuer is the site root, so a discovery document is correct on the first boot.
 */
class OAuthSettings
{
    public const OFFLINE_ACCESS = 'offline_access';

    public function enabled(): bool
    {
        return (bool) $this->config('enabled', true);
    }

    /**
     * The protected resource identifier clients must echo back in `resource`.
     */
    public function resource(): string
    {
        $configured = trim((string) ($this->config('resource') ?? ''));

        return $configured !== '' ? rtrim($configured, '/') : url('/api/v1/vendor-mcp');
    }

    public function issuer(): string
    {
        $configured = trim((string) ($this->config('issuer') ?? ''));

        return $configured !== '' ? rtrim($configured, '/') : rtrim(url('/'), '/');
    }

    public function authorizeEndpoint(): string
    {
        return url('/oauth/authorize');
    }

    public function tokenEndpoint(): string
    {
        return url('/oauth/token');
    }

    public function registrationEndpoint(): string
    {
        return url('/oauth/register');
    }

    public function revocationEndpoint(): string
    {
        return url('/oauth/revoke');
    }

    public function codeTtl(): int
    {
        return max(10, (int) $this->config('code_ttl', 60));
    }

    public function accessTokenTtl(): int
    {
        return max(60, (int) $this->config('access_token_ttl', 3600));
    }

    public function refreshTokenTtl(): int
    {
        return max(300, (int) $this->config('refresh_token_ttl', 2592000));
    }

    public function defaultScope(): string
    {
        $scope = trim((string) $this->config('default_scope', 'vendor:read'));

        return $scope === '' ? 'vendor:read' : $scope;
    }

    /**
     * Scopes a vendor may tick on the consent screen. The read scope is always
     * granted; everything else is opt-in, including the base write and payout
     * abilities. A client may ask for any of them, but only what the vendor ticks
     * is granted, so an app can never widen its own access.
     *
     * @return string[]
     */
    public function consentScopes(): array
    {
        return array_values(array_unique(array_filter(array_map(
            'strval',
            (array) $this->config('consent_scopes', [])
        ))));
    }

    /**
     * @return string[]
     */
    public function redirectPatterns(): array
    {
        return array_values(array_unique(array_filter(array_map(
            'strval',
            (array) $this->config('redirect_allowlist', [])
        ))));
    }

    public function registrationEnabled(): bool
    {
        return (bool) $this->config('registration.enabled', true);
    }

    public function maxClientsPerIp(): int
    {
        return max(1, (int) $this->config('registration.max_clients_per_ip', 20));
    }

    public function maxRedirectUris(): int
    {
        return max(1, (int) $this->config('registration.max_redirect_uris', 5));
    }

    public function unusedClientDays(): int
    {
        return max(1, (int) $this->config('registration.unused_client_days', 30));
    }

    /**
     * @return string[]
     */
    public function metadataScopes(): array
    {
        $abilities = array_values(array_unique(array_filter(array_map(
            'strval',
            (array) config('plugins.mcp-vendor-api.general.abilities', [])
        ))));

        $abilities[] = self::OFFLINE_ACCESS;

        return array_values(array_unique($abilities));
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return config('plugins.mcp-vendor-api.general.oauth.'.$key, $default);
    }
}
