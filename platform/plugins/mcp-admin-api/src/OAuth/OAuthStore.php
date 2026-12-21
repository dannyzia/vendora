<?php

namespace Botble\McpAdminApi\OAuth;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * All persistence for the Admin MCP OAuth server: clients, codes and
 * refresh-token families.
 *
 * Only hashes of codes and refresh tokens are ever written, so a leaked database
 * row cannot be replayed. Deleting a family also deletes the Sanctum access tokens
 * it issued, which is what makes a stolen refresh token worthless after rotation.
 */
class OAuthStore
{
    public function newFamilyId(): string
    {
        return Str::random(48);
    }

    public function newClientId(): string
    {
        return 'vadm_'.Str::random(40);
    }

    public function newSecret(): string
    {
        return Str::random(64);
    }

    public function newToken(): string
    {
        return Str::random(64);
    }

    public function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    // ---------------------------------------------------------------------
    // Clients
    // ---------------------------------------------------------------------

    /**
     * @param  array{client_id: string, name?: string, redirect_uris: array<int, string>, token_endpoint_auth_method?: string, client_secret?: string|null, ip_address?: string|null}  $attributes
     * @return array<string, mixed>
     */
    public function createClient(array $attributes): array
    {
        DB::table('mcp_admin_oauth_clients')->insert([
            'client_id' => $attributes['client_id'],
            'name' => (string) ($attributes['name'] ?? ''),
            'redirect_uris' => json_encode(array_values($attributes['redirect_uris'])),
            'token_endpoint_auth_method' => (string) ($attributes['token_endpoint_auth_method'] ?? 'none'),
            'client_secret_hash' => isset($attributes['client_secret'])
                ? $this->hash((string) $attributes['client_secret'])
                : null,
            'ip_address' => $attributes['ip_address'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->findClient($attributes['client_id']) ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findClient(string $clientId): ?array
    {
        if ($clientId === '') {
            return null;
        }

        $row = DB::table('mcp_admin_oauth_clients')->where('client_id', $clientId)->first();

        if (! $row) {
            return null;
        }

        return [
            'client_id' => (string) $row->client_id,
            'name' => (string) $row->name,
            'redirect_uris' => $this->jsonList($row->redirect_uris),
            'token_endpoint_auth_method' => (string) $row->token_endpoint_auth_method,
            'secret_hash' => $row->client_secret_hash !== null ? (string) $row->client_secret_hash : null,
            'user_id' => $row->user_id !== null ? (int) $row->user_id : null,
        ];
    }

    /**
     * Verify client authentication. A public client (no stored secret) must send
     * `none`; a confidential client must present its secret, and a wrong or missing
     * secret is the same 401.
     *
     * @return array<string, mixed>
     */
    public function authenticateClient(string $clientId, ?string $secret, string $method): array
    {
        $client = $this->findClient($clientId);

        if ($client === null) {
            throw OAuthException::invalidClient('Unknown client.');
        }

        $storedHash = $client['secret_hash'];

        if ($storedHash === null) {
            if ($method !== 'none') {
                throw OAuthException::invalidClient('This client is public and must not send a client secret.');
            }

            return $client;
        }

        if ($method === 'none' || $secret === null || $secret === '') {
            throw OAuthException::invalidClient('This client must authenticate with its client secret.');
        }

        if (! hash_equals($storedHash, $this->hash($secret))) {
            throw OAuthException::invalidClient('Invalid client credentials.');
        }

        $this->touchClient($clientId);

        return $client;
    }

    public function touchClient(string $clientId): void
    {
        DB::table('mcp_admin_oauth_clients')
            ->where('client_id', $clientId)
            ->update(['last_used_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Pin a client to the administrator who approved it, so the same registration
     * cannot be reused to obtain a grant for a different admin account.
     */
    public function bindClientToUser(string $clientId, int $userId): void
    {
        DB::table('mcp_admin_oauth_clients')
            ->where('client_id', $clientId)
            ->whereNull('user_id')
            ->update(['user_id' => $userId, 'updated_at' => now()]);
    }

    public function countClientsFromIp(string $ip): int
    {
        return (int) DB::table('mcp_admin_oauth_clients')->where('ip_address', $ip)->count();
    }

    /**
     * Delete dynamically registered clients that never completed a consent, along
     * with every code and refresh token they hold.
     */
    public function pruneUnusedClients(int $days): int
    {
        $clientIds = DB::table('mcp_admin_oauth_clients')
            ->whereNull('last_used_at')
            ->where('created_at', '<', now()->subDays(max(1, $days)))
            ->pluck('client_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        if ($clientIds === []) {
            return 0;
        }

        $this->forgetClients($clientIds);

        return count($clientIds);
    }

    /**
     * @param  array<int, string>  $clientIds
     */
    public function forgetClients(array $clientIds): int
    {
        if ($clientIds === []) {
            return 0;
        }

        $families = DB::table('mcp_admin_oauth_refresh_tokens')
            ->whereIn('client_id', $clientIds)
            ->pluck('family_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        foreach ($families as $familyId) {
            $this->revokeFamily($familyId);
        }

        DB::table('mcp_admin_oauth_codes')->whereIn('client_id', $clientIds)->delete();

        return (int) DB::table('mcp_admin_oauth_clients')->whereIn('client_id', $clientIds)->delete();
    }

    // ---------------------------------------------------------------------
    // Authorization codes
    // ---------------------------------------------------------------------

    /**
     * @param  array{user_id: int, client_id: string, family_id: string, redirect_uri: string, scope: string, code_challenge: string, resource?: string|null, ttl: int}  $attributes
     */
    public function createCode(array $attributes): string
    {
        $code = $this->newToken();

        DB::table('mcp_admin_oauth_codes')->insert([
            'code_hash' => $this->hash($code),
            'client_id' => $attributes['client_id'],
            'family_id' => $attributes['family_id'],
            'user_id' => $attributes['user_id'],
            'redirect_uri' => $attributes['redirect_uri'],
            'scope' => $attributes['scope'],
            'code_challenge' => $attributes['code_challenge'],
            'code_challenge_method' => 'S256',
            'resource' => $attributes['resource'] ?? null,
            'expires_at' => now()->addSeconds($attributes['ttl']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $code;
    }

    /**
     * @return array{id: int, client_id: string, family_id: string, user_id: int, redirect_uri: string, scope: string, code_challenge: string, resource: string|null, expires_at: Carbon, consumed_at: Carbon|null}|null
     */
    public function findCode(string $code): ?array
    {
        if ($code === '') {
            return null;
        }

        $row = DB::table('mcp_admin_oauth_codes')->where('code_hash', $this->hash($code))->first();

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'client_id' => (string) $row->client_id,
            'family_id' => (string) $row->family_id,
            'user_id' => (int) $row->user_id,
            'redirect_uri' => (string) $row->redirect_uri,
            'scope' => (string) $row->scope,
            'code_challenge' => (string) $row->code_challenge,
            'resource' => $row->resource !== null ? (string) $row->resource : null,
            'expires_at' => Carbon::parse($row->expires_at),
            'consumed_at' => $row->consumed_at !== null ? Carbon::parse($row->consumed_at) : null,
        ];
    }

    /**
     * Single-use: only the request that wins the conditional update may exchange it.
     */
    public function consumeCode(int $id): bool
    {
        return DB::table('mcp_admin_oauth_codes')
            ->where('id', $id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'updated_at' => now()]) === 1;
    }

    // ---------------------------------------------------------------------
    // Refresh tokens
    // ---------------------------------------------------------------------

    /**
     * @param  array{user_id: int, client_id: string, family_id: string, scope: string, access_token_id?: int|null, expires_at?: Carbon|null}  $attributes
     */
    public function createRefreshToken(array $attributes): string
    {
        $token = $this->newToken();

        DB::table('mcp_admin_oauth_refresh_tokens')->insert([
            'token_hash' => $this->hash($token),
            'family_id' => $attributes['family_id'],
            'client_id' => $attributes['client_id'],
            'user_id' => $attributes['user_id'],
            'scope' => $attributes['scope'],
            'access_token_id' => $attributes['access_token_id'] ?? null,
            'expires_at' => $attributes['expires_at'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    /**
     * @return array{id: int, family_id: string, client_id: string, user_id: int, scope: string, access_token_id: int|null, expires_at: Carbon|null, consumed_at: Carbon|null, revoked_at: Carbon|null}|null
     */
    public function findRefreshToken(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $row = DB::table('mcp_admin_oauth_refresh_tokens')->where('token_hash', $this->hash($token))->first();

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'family_id' => (string) $row->family_id,
            'client_id' => (string) $row->client_id,
            'user_id' => (int) $row->user_id,
            'scope' => (string) $row->scope,
            'access_token_id' => $row->access_token_id !== null ? (int) $row->access_token_id : null,
            'expires_at' => $row->expires_at !== null ? Carbon::parse($row->expires_at) : null,
            'consumed_at' => $row->consumed_at !== null ? Carbon::parse($row->consumed_at) : null,
            'revoked_at' => $row->revoked_at !== null ? Carbon::parse($row->revoked_at) : null,
        ];
    }

    public function consumeRefreshToken(int $id): bool
    {
        return DB::table('mcp_admin_oauth_refresh_tokens')
            ->where('id', $id)
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->update(['consumed_at' => now(), 'updated_at' => now()]) === 1;
    }

    /**
     * Revoke a whole family: every refresh token row and every Sanctum access token
     * it issued. A replay of a rotated token calls this, so the thief and the real
     * client are both locked out rather than the stolen token staying usable.
     */
    public function revokeFamily(string $familyId): int
    {
        $rows = DB::table('mcp_admin_oauth_refresh_tokens')
            ->where('family_id', $familyId)
            ->get(['access_token_id']);

        $accessTokenIds = $rows
            ->pluck('access_token_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($accessTokenIds !== []) {
            PersonalAccessToken::query()->whereIn('id', $accessTokenIds)->delete();
        }

        return (int) DB::table('mcp_admin_oauth_refresh_tokens')
            ->where('family_id', $familyId)
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Every OAuth credential one administrator holds, used when their access is
     * removed or a connection is revoked from the panel.
     */
    public function purgeUser(int $userId): int
    {
        $families = DB::table('mcp_admin_oauth_refresh_tokens')
            ->where('user_id', $userId)
            ->pluck('family_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        foreach ($families as $familyId) {
            $this->revokeFamily($familyId);
        }

        DB::table('mcp_admin_oauth_codes')->where('user_id', $userId)->delete();

        return count($families);
    }

    // ---------------------------------------------------------------------

    /**
     * @return array<int, string>
     */
    protected function jsonList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_map('strval', $value));
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }
}
