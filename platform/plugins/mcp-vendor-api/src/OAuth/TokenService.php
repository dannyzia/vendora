<?php

namespace Botble\McpVendorApi\OAuth;

use Botble\Marketplace\Models\Vendor;

/**
 * Issues the Sanctum access token behind an OAuth grant.
 *
 * The token is created directly on the vendor with `mcp-oauth:{client_id}` as its
 * name, never through VendorMcpTokenService::create(), because that helper clamps
 * a name to 60 characters and the client id matters for revocation and support.
 * Each grant also mints a rotating refresh token in the same family.
 */
class TokenService
{
    public function __construct(
        protected OAuthStore $store,
        protected OAuthSettings $settings
    ) {}

    /**
     * @param  string[]  $abilities
     * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string, scope: string}
     */
    public function issue(
        Vendor $vendor,
        string $clientId,
        array $abilities,
        ?string $familyId = null,
        ?string $resource = null
    ): array {
        $abilities = array_values(array_unique(array_filter($abilities)));
        $familyId ??= $this->store->newFamilyId();

        $accessToken = $vendor->createToken(
            'mcp-oauth:'.$clientId,
            $abilities,
            now()->addSeconds($this->settings->accessTokenTtl())
        );

        $refreshToken = $this->store->createRefreshToken([
            'vendor_id' => (int) $vendor->getKey(),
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
     * Revocation by token value, as `POST /oauth/revoke` does it.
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
