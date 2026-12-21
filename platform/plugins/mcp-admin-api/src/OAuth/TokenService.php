<?php

namespace Botble\McpAdminApi\OAuth;

use Botble\ACL\Models\User;

/**
 * Issues the Sanctum access token behind an OAuth grant.
 *
 * The access token is a normal Sanctum token on the administrator account whose
 * abilities are exactly the granted scopes, so `auth:sanctum`, EnsureAdminSanctumUser,
 * the per-method ability middleware and the mcp:system gate all keep working
 * unchanged. Each grant also mints a rotating refresh token in the same family.
 */
class TokenService
{
    public function __construct(
        protected OAuthStore $store,
        protected OAuthSettings $settings
    ) {}

    /**
     * @param  array<int, string>  $abilities
     * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string, scope: string}
     */
    public function issue(
        User $user,
        string $clientId,
        array $abilities,
        ?string $familyId = null,
        ?string $resource = null
    ): array {
        $abilities = array_values(array_unique(array_filter($abilities)));
        $familyId ??= $this->store->newFamilyId();

        $accessToken = $user->createToken(
            'mcp-oauth:'.$clientId,
            $abilities,
            now()->addSeconds($this->settings->accessTokenTtl())
        );

        $refreshToken = $this->store->createRefreshToken([
            'user_id' => (int) $user->getKey(),
            'client_id' => $clientId,
            'family_id' => $familyId,
            'scope' => implode(' ', $abilities),
            'access_token_id' => (int) $accessToken->accessToken->getKey(),
            'expires_at' => now()->addSeconds($this->settings->refreshTokenTtl()),
        ]);

        return [
            'access_token' => $accessToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $this->settings->accessTokenTtl(),
            'refresh_token' => $refreshToken,
            'scope' => implode(' ', $abilities),
        ];
    }

    public function revokeFamily(string $familyId): int
    {
        return $this->store->revokeFamily($familyId);
    }

    /**
     * Revocation by token value, as `POST /admin-mcp/oauth/revoke` does it.
     */
    public function revokeByRefreshToken(string $plainToken): bool
    {
        $row = $this->store->findRefreshToken($plainToken);

        if ($row === null) {
            return false;
        }

        $this->store->revokeFamily($row['family_id']);

        return true;
    }
}
