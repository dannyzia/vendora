<?php

namespace Botble\McpAdminApi\OAuth;

/**
 * Reads the plugin's `oauth` config block once per call and normalises it.
 *
 * Every default works without a new environment variable: the canonical
 * resource is this installation's own admin MCP endpoint and the issuer is the
 * `/admin-mcp` path, so the discovery document is correct on the first boot.
 *
 * The issuer is deliberately NOT the site root: mcp-vendor-api already owns
 * `/.well-known/oauth-authorization-server` on this host, and RFC 8414 lets a
 * second authorization server live under `/.well-known/oauth-authorization-server/admin-mcp`.
 */
class OAuthSettings
{
    public const OFFLINE_ACCESS = 'offline_access';

    public function enabled(): bool
    {
        return (bool) $this->config('enabled', true);
    }

    /**
     * The protected resource identifier clients echo back in `resource`.
     */
    public function resource(): string
    {
        $configured = trim((string) ($this->config('resource') ?? ''));

        return $configured !== '' ? rtrim($configured, '/') : url('/api/v1/admin-mcp/mcp');
    }

    public function issuer(): string
    {
        $configured = trim((string) ($this->config('issuer') ?? ''));

        return $configured !== '' ? rtrim($configured, '/') : url('/admin-mcp');
    }

    public function authorizeEndpoint(): string
    {
        return url('/admin-mcp/oauth/authorize');
    }

    public function tokenEndpoint(): string
    {
        return url('/admin-mcp/oauth/token');
    }

    public function registrationEndpoint(): string
    {
        return url('/admin-mcp/oauth/register');
    }

    public function revocationEndpoint(): string
    {
        return url('/admin-mcp/oauth/revoke');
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
        $scope = trim((string) $this->config('default_scope', 'mcp:read'));

        return $scope === '' ? 'mcp:read' : $scope;
    }

    /**
     * Scopes an administrator may tick on the consent screen. The read scope is
     * always granted; everything else is opt-in, including write, delete and the
     * platform-administration scope. A client can ask for any of them, but only
     * what the administrator ticks is granted.
     *
     * @return array<int, string>
     */
    public function consentScopes(): array
    {
        return array_values(array_unique(array_filter(array_map(
            'strval',
            (array) $this->config('consent_scopes', [])
        ))));
    }

    /**
     * @return array<int, string>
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
     * @return array<int, string>
     */
    public function metadataScopes(): array
    {
        $abilities = array_values(array_unique(array_filter(array_map(
            'strval',
            (array) config('plugins.mcp-admin-api.general.abilities', [])
        ))));

        $abilities[] = self::OFFLINE_ACCESS;

        return array_values(array_unique($abilities));
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return config('plugins.mcp-admin-api.general.oauth.'.$key, $default);
    }
}
