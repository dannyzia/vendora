<?php

namespace Botble\McpVendorApi\Services;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The only place vendor MCP tokens are created, listed or destroyed.
 *
 * Every method is scoped to one Vendor instance, so a caller can never reach another
 * vendor's tokens by passing an id: `revokeToken()` answers false for a foreign id.
 * Stored token hashes are never serialized; a plaintext token leaves this class only
 * through the NewAccessToken returned by create()/rotate()/ensure().
 */
class VendorMcpTokenService
{
    public function __construct(protected OAuthStore $oauth) {}

    public function allowedAbilities(): array
    {
        return array_values(array_unique(array_filter(array_map(
            'strval',
            array_values((array) config('plugins.mcp-vendor-api.general.abilities', []))
        ))));
    }

    /**
     * Abilities a newly provisioned token receives. Null in config means "all scopes".
     */
    public function defaultAbilities(): array
    {
        $configured = config('plugins.mcp-vendor-api.general.automation.token_abilities');

        if (is_array($configured) && $configured !== []) {
            return $this->normaliseAbilities($configured);
        }

        return $this->allowedAbilities();
    }

    /**
     * @param  array<int, mixed>  $abilities
     * @return string[]
     *
     * @throws InvalidArgumentException
     */
    public function normaliseAbilities(array $abilities): array
    {
        $abilities = array_values(array_unique(array_filter(array_map(
            static fn (mixed $ability): string => trim((string) $ability),
            $abilities
        ))));

        if ($abilities === []) {
            throw new InvalidArgumentException('At least one ability is required.');
        }

        $unknown = array_values(array_diff($abilities, $this->allowedAbilities()));

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Unknown abilities: %s. Allowed abilities: %s.',
                implode(', ', $unknown),
                implode(', ', $this->allowedAbilities())
            ));
        }

        return $abilities;
    }

    public function tokenName(?string $name = null): string
    {
        $name = trim((string) ($name ?? config('plugins.mcp-vendor-api.general.automation.token_name', 'vendor-mcp')));

        return $name === '' ? 'vendor-mcp' : mb_substr($name, 0, 60);
    }

    /**
     * Metadata only — the tokenable hash column is deliberately not selected into the
     * payload, so it can never leak through the vendor page or the JSON surface.
     */
    public function tokens(Vendor $vendor): Collection
    {
        return $vendor->tokens()
            ->orderByDesc('id')
            ->get()
            ->map(fn (PersonalAccessToken $token): array => [
                'id' => (int) $token->getKey(),
                'name' => (string) $token->name,
                'abilities' => array_values((array) $token->abilities),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'never_expires' => $token->expires_at === null,
                'expired' => $token->expires_at !== null && $token->expires_at->isPast(),
                'created_at' => $token->created_at?->toIso8601String(),
            ]);
    }

    public function hasUsableToken(Vendor $vendor, ?string $name = null): bool
    {
        return $this->usableToken($vendor, $name) !== null;
    }

    public function usableToken(Vendor $vendor, ?string $name = null): ?PersonalAccessToken
    {
        $query = $vendor->tokens();

        if ($name !== null) {
            $query->where('name', $this->tokenName($name));
        }

        return $query->get()
            ->first(static fn (PersonalAccessToken $token): bool => $token->expires_at === null
                || ! $token->expires_at->isPast());
    }

    /**
     * Idempotent provisioning: returns null when the vendor already holds a usable
     * token with that name, so a repeated activation never piles up credentials.
     */
    public function ensure(
        Vendor $vendor,
        ?array $abilities = null,
        ?string $name = null,
        ?int $expiresInDays = null
    ): ?NewAccessToken {
        $name = $this->tokenName($name);

        if ($this->hasUsableToken($vendor, $name)) {
            return null;
        }

        return $this->create($vendor, $abilities, $name, $expiresInDays);
    }

    public function create(
        Vendor $vendor,
        ?array $abilities = null,
        ?string $name = null,
        ?int $expiresInDays = null
    ): NewAccessToken {
        $abilities = $abilities === null
            ? $this->defaultAbilities()
            : $this->normaliseAbilities($abilities);

        $days = $expiresInDays ?? (int) config('plugins.mcp-vendor-api.general.automation.token_expires_days', 0);
        $expiresAt = $days > 0 ? now()->addDays($days) : null;

        return $vendor->createToken($this->tokenName($name), $abilities, $expiresAt);
    }

    /**
     * Replace the vendor's token(s) with the same name. The previous plaintext value
     * stops working the moment this returns.
     */
    public function rotate(
        Vendor $vendor,
        ?array $abilities = null,
        ?string $name = null,
        ?int $expiresInDays = null
    ): NewAccessToken {
        $name = $this->tokenName($name);

        $this->revokeNamed($vendor, $name);

        return $this->create($vendor, $abilities, $name, $expiresInDays);
    }

    public function revokeNamed(Vendor $vendor, ?string $name = null): int
    {
        $name = $this->tokenName($name);

        $ids = $vendor->tokens()
            ->where('name', $name)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        // An OAuth family holding one of these tokens dies with it.
        $this->oauth->purgeForAccessTokens($ids);

        $vendor->tokens()->where('name', $name)->delete();

        return count($ids);
    }

    /**
     * Revoke one token owned by this vendor. A token belonging to anyone else is simply
     * not found, so an id from another store cannot be used to probe or delete.
     */
    public function revokeToken(Vendor $vendor, int $tokenId): bool
    {
        $token = $vendor->tokens()->whereKey($tokenId)->first();

        if (! $token instanceof PersonalAccessToken) {
            return false;
        }

        $this->oauth->purgeForAccessTokens([(int) $token->getKey()]);

        return (bool) $token->delete();
    }

    public function revokeAll(Vendor $vendor): int
    {
        $ids = $vendor->tokens()
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $this->oauth->purgeForAccessTokens($ids);
        $this->oauth->deleteCodesForVendor((int) $vendor->getKey());

        $vendor->tokens()->delete();

        return count($ids);
    }

    public function count(Vendor $vendor): int
    {
        return $vendor->tokens()->count();
    }
}
