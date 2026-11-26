<?php

namespace Botble\McpVendorApi\OAuth;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * All persistence for the OAuth server: clients, codes and refresh-token families.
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
        return 'vnd_'.Str::random(40);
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
     * @param  array{client_id: string, name?: string, redirect_uris: string[], token_endpoint_auth_method?: string, client_secret?: string|null, vendor_id?: int|null, ip_address?: string|null}  $attributes
     * @return array<string, mixed>
     */
    public function createClient(array $attributes): array
    {
        DB::table('mcp_oauth_clients')->insert([
            'client_id' => $attributes['client_id'],
            'name' => (string) ($attributes['name'] ?? ''),
            'redirect_uris' => json_encode(array_values($attributes['redirect_uris'])),
            'token_endpoint_auth_method' => (string) ($attributes['token_endpoint_auth_method'] ?? 'none'),
            'client_secret_hash' => isset($attributes['client_secret'])
                ? $this->hash((string) $attributes['client_secret'])
                : null,
            'vendor_id' => $attributes['vendor_id'] ?? null,
            'ip_address' => $attributes['ip_address'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->findClient($attributes['client_id']) ?? [];
    }

    /**
     * Pin a client to one vendor. Used by administrators and by the tests that
     * prove a pre-registered client cannot authorize anyone else.
     *
     * @param  string[]  $redirectUris
     * @return array<string, mixed>
     */
    public function preregister(
        int $vendorId,
        string $clientId,
        array $redirectUris,
        ?string $secret = null,
        string $name = ''
    ): array {
        DB::table('mcp_oauth_preregistered_clients')->insert([
            'vendor_id' => $vendorId,
            'client_id' => $clientId,
            'secret_hash' => $secret !== null ? $this->hash($secret) : null,
            'name' => $name,
            'redirect_uris' => json_encode(array_values($redirectUris)),
            'created_at' => now(),
        ]);

        return $this->findClient($clientId) ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findClient(string $clientId): ?array
    {
        if ($clientId === '') {
            return null;
        }

        $row = DB::table('mcp_oauth_clients')->where('client_id', $clientId)->first();

        if ($row) {
            return [
                'client_id' => (string) $row->client_id,
                'name' => (string) $row->name,
                'redirect_uris' => $this->jsonList($row->redirect_uris),
                'token_endpoint_auth_method' => (string) $row->token_endpoint_auth_method,
                'secret_hash' => $row->client_secret_hash !== null ? (string) $row->client_secret_hash : null,
                'vendor_id' => $row->vendor_id !== null ? (int) $row->vendor_id : null,
                'source' => 'dynamic',
            ];
        }

        $row = DB::table('mcp_oauth_preregistered_clients')->where('client_id', $clientId)->first();

        if (! $row) {
            return null;
        }

        $secretHash = $row->secret_hash !== null ? (string) $row->secret_hash : null;

        return [
            'client_id' => (string) $row->client_id,
            'name' => (string) $row->name,
            'redirect_uris' => $this->jsonList($row->redirect_uris),
            'token_endpoint_auth_method' => $secretHash !== null ? 'client_secret_post' : 'none',
            'secret_hash' => $secretHash,
            'vendor_id' => $row->vendor_id !== null ? (int) $row->vendor_id : null,
            'source' => 'preregistered',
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
        DB::table('mcp_oauth_clients')
            ->where('client_id', $clientId)
            ->update(['last_used_at' => now(), 'updated_at' => now()]);

        DB::table('mcp_oauth_preregistered_clients')
            ->where('client_id', $clientId)
            ->update(['last_used_at' => now()]);
    }

    public function bindClientToVendor(string $clientId, int $vendorId): void
    {
        DB::table('mcp_oauth_clients')
            ->where('client_id', $clientId)
            ->whereNull('vendor_id')
            ->update(['vendor_id' => $vendorId, 'updated_at' => now()]);
    }

    public function countClientsFromIp(string $ip): int
    {
        return (int) DB::table('mcp_oauth_clients')->where('ip_address', $ip)->count();
    }

    /**
     * Credentials a vendor generated for themselves, without ever exposing the
     * stored secret hash.
     *
     * @return array<int, array{client_id: string, name: string, redirect_uris: string[], has_secret: bool, created_at: Carbon|null, last_used_at: Carbon|null}>
     */
    public function preregisteredForVendor(int $vendorId): array
    {
        return DB::table('mcp_oauth_preregistered_clients')
            ->where('vendor_id', $vendorId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $row): array => [
                'client_id' => (string) $row->client_id,
                'name' => (string) $row->name,
                'redirect_uris' => $this->jsonList($row->redirect_uris),
                'has_secret' => $row->secret_hash !== null,
                'created_at' => $row->created_at !== null ? Carbon::parse($row->created_at) : null,
                'last_used_at' => $row->last_used_at !== null ? Carbon::parse($row->last_used_at) : null,
            ])
            ->all();
    }

    public function deletePreregisteredForVendor(int $vendorId): int
    {
        return (int) DB::table('mcp_oauth_preregistered_clients')
            ->where('vendor_id', $vendorId)
            ->delete();
    }

    /**
     * Every grant family a client still holds: rotating a client's secret must not
     * leave the old client id able to refresh.
     */
    public function revokeGrantsForClient(string $clientId): int
    {
        $families = DB::table('mcp_oauth_refresh_tokens')
            ->where('client_id', $clientId)
            ->pluck('family_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        foreach ($families as $familyId) {
            $this->revokeFamily($familyId);
        }

        DB::table('mcp_oauth_codes')->where('client_id', $clientId)->delete();

        return count($families);
    }

    /**
     * The vendor dashboard's "Connected apps" list. One row per live refresh-token
     * family, which is one connection: rotating a refresh token keeps its family.
     *
     * @return array<int, array{family_id: string, client_id: string, client_name: string, scopes: string[], connected_at: Carbon|null, last_used_at: Carbon|null, expires_at: Carbon|null, access_tokens: int}>
     */
    public function connectionsForVendor(int $vendorId): array
    {
        $rows = DB::table('mcp_oauth_refresh_tokens')
            ->where('vendor_id', $vendorId)
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->get(['family_id', 'client_id', 'scope', 'access_token_id', 'expires_at', 'created_at']);

        if ($rows->isEmpty()) {
            return [];
        }

        $clientIds = $rows->pluck('client_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values()
            ->all();

        $names = $this->clientNames($clientIds);

        $accessTokenIds = $rows->pluck('access_token_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $accessTokens = $accessTokenIds === []
            ? collect()
            : PersonalAccessToken::query()
                ->whereIn('id', $accessTokenIds)
                ->get(['id', 'expires_at', 'last_used_at'])
                ->keyBy('id');

        $connections = [];

        foreach ($rows as $row) {
            $family = (string) $row->family_id;
            $clientId = (string) $row->client_id;
            $scopes = array_values(array_unique(array_filter(
                preg_split('/\s+/', trim((string) $row->scope)) ?: []
            )));

            $createdAt = $row->created_at !== null ? Carbon::parse($row->created_at) : null;
            $expiresAt = $row->expires_at !== null ? Carbon::parse($row->expires_at) : null;

            $token = $row->access_token_id !== null
                ? $accessTokens->get((int) $row->access_token_id)
                : null;

            if (! isset($connections[$family])) {
                $connections[$family] = [
                    'family_id' => $family,
                    'client_id' => $clientId,
                    'client_name' => $names[$clientId] ?? $clientId,
                    'scopes' => $scopes,
                    'connected_at' => $createdAt,
                    'last_used_at' => null,
                    'expires_at' => $expiresAt,
                    'access_tokens' => 0,
                ];
            }

            $connections[$family]['scopes'] = array_values(array_unique(array_merge(
                $connections[$family]['scopes'],
                $scopes
            )));

            if ($createdAt !== null
                && ($connections[$family]['connected_at'] === null || $createdAt->lt($connections[$family]['connected_at']))) {
                $connections[$family]['connected_at'] = $createdAt;
            }

            if ($expiresAt !== null
                && ($connections[$family]['expires_at'] === null || $expiresAt->gt($connections[$family]['expires_at']))) {
                $connections[$family]['expires_at'] = $expiresAt;
            }

            if ($token !== null) {
                $connections[$family]['access_tokens']++;

                $lastUsed = $token->last_used_at !== null ? Carbon::parse($token->last_used_at) : null;

                if ($lastUsed !== null
                    && ($connections[$family]['last_used_at'] === null || $lastUsed->gt($connections[$family]['last_used_at']))) {
                    $connections[$family]['last_used_at'] = $lastUsed;
                }
            }
        }

        return array_values($connections);
    }

    /**
     * Revoke one connection, but only when it belongs to this vendor: a family id
     * from another store is simply not found.
     */
    public function revokeConnection(int $vendorId, string $familyId): bool
    {
        $exists = DB::table('mcp_oauth_refresh_tokens')
            ->where('family_id', $familyId)
            ->where('vendor_id', $vendorId)
            ->whereNull('revoked_at')
            ->exists();

        if (! $exists) {
            return false;
        }

        $this->revokeFamily($familyId);

        return true;
    }

    /**
     * Display names for a set of client ids, taken from the dynamic table first and
     * the pre-registered table second.
     *
     * @param  string[]  $clientIds
     * @return array<string, string>
     */
    protected function clientNames(array $clientIds): array
    {
        if ($clientIds === []) {
            return [];
        }

        $names = [];

        foreach (['mcp_oauth_clients', 'mcp_oauth_preregistered_clients'] as $table) {
            DB::table($table)
                ->whereIn('client_id', $clientIds)
                ->get(['client_id', 'name'])
                ->each(function (object $row) use (&$names): void {
                    $name = trim((string) $row->name);

                    if ($name !== '' && ! isset($names[(string) $row->client_id])) {
                        $names[(string) $row->client_id] = $name;
                    }
                });
        }

        return $names;
    }

    /**
     * Delete dynamically registered clients that never completed a consent, along
     * with every code and refresh token they hold.
     */
    public function pruneUnusedClients(int $days): int
    {
        $clientIds = DB::table('mcp_oauth_clients')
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
     * @param  string[]  $clientIds
     */
    public function forgetClients(array $clientIds): int
    {
        if ($clientIds === []) {
            return 0;
        }

        $families = DB::table('mcp_oauth_refresh_tokens')
            ->whereIn('client_id', $clientIds)
            ->pluck('family_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        foreach ($families as $familyId) {
            $this->revokeFamily($familyId);
        }

        DB::table('mcp_oauth_codes')->whereIn('client_id', $clientIds)->delete();

        return (int) DB::table('mcp_oauth_clients')->whereIn('client_id', $clientIds)->delete();
    }

    // ---------------------------------------------------------------------
    // Authorization codes
    // ---------------------------------------------------------------------

    /**
     * @param  array{vendor_id: int, client_id: string, family_id: string, redirect_uri: string, scope: string, code_challenge: string, resource?: string|null, ttl: int}  $attributes
     */
    public function createCode(array $attributes): string
    {
        $code = $this->newToken();

        DB::table('mcp_oauth_codes')->insert([
            'code_hash' => $this->hash($code),
            'client_id' => $attributes['client_id'],
            'family_id' => $attributes['family_id'],
            'vendor_id' => $attributes['vendor_id'],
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
     * @return array{id: int, client_id: string, family_id: string, vendor_id: int, redirect_uri: string, scope: string, code_challenge: string, resource: string|null, expires_at: Carbon, consumed_at: Carbon|null}|null
     */
    public function findCode(string $code): ?array
    {
        if ($code === '') {
            return null;
        }

        $row = DB::table('mcp_oauth_codes')->where('code_hash', $this->hash($code))->first();

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'client_id' => (string) $row->client_id,
            'family_id' => (string) $row->family_id,
            'vendor_id' => (int) $row->vendor_id,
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
        return DB::table('mcp_oauth_codes')
            ->where('id', $id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'updated_at' => now()]) === 1;
    }

    public function deleteCodesForVendor(int $vendorId): int
    {
        return (int) DB::table('mcp_oauth_codes')->where('vendor_id', $vendorId)->delete();
    }

    // ---------------------------------------------------------------------
    // Refresh tokens
    // ---------------------------------------------------------------------

    /**
     * @param  array{vendor_id: int, client_id: string, family_id: string, scope: string, access_token_id?: int|null, expires_at?: Carbon|null}  $attributes
     */
    public function createRefreshToken(array $attributes): string
    {
        $token = $this->newToken();

        DB::table('mcp_oauth_refresh_tokens')->insert([
            'token_hash' => $this->hash($token),
            'family_id' => $attributes['family_id'],
            'client_id' => $attributes['client_id'],
            'vendor_id' => $attributes['vendor_id'],
            'scope' => $attributes['scope'],
            'access_token_id' => $attributes['access_token_id'] ?? null,
            'expires_at' => $attributes['expires_at'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    /**
     * @return array{id: int, family_id: string, client_id: string, vendor_id: int, scope: string, access_token_id: int|null, expires_at: Carbon|null, consumed_at: Carbon|null, revoked_at: Carbon|null}|null
     */
    public function findRefreshToken(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $row = DB::table('mcp_oauth_refresh_tokens')->where('token_hash', $this->hash($token))->first();

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'family_id' => (string) $row->family_id,
            'client_id' => (string) $row->client_id,
            'vendor_id' => (int) $row->vendor_id,
            'scope' => (string) $row->scope,
            'access_token_id' => $row->access_token_id !== null ? (int) $row->access_token_id : null,
            'expires_at' => $row->expires_at !== null ? Carbon::parse($row->expires_at) : null,
            'consumed_at' => $row->consumed_at !== null ? Carbon::parse($row->consumed_at) : null,
            'revoked_at' => $row->revoked_at !== null ? Carbon::parse($row->revoked_at) : null,
        ];
    }

    public function consumeRefreshToken(int $id): bool
    {
        return DB::table('mcp_oauth_refresh_tokens')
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
        $rows = DB::table('mcp_oauth_refresh_tokens')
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

        return (int) DB::table('mcp_oauth_refresh_tokens')
            ->where('family_id', $familyId)
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Family revocation driven by a Sanctum token being revoked from the vendor
     * panel, the artisan command or the access-sync hooks.
     *
     * @param  array<int, int>  $accessTokenIds
     */
    public function purgeForAccessTokens(array $accessTokenIds): int
    {
        if ($accessTokenIds === []) {
            return 0;
        }

        $families = DB::table('mcp_oauth_refresh_tokens')
            ->whereIn('access_token_id', $accessTokenIds)
            ->pluck('family_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        foreach ($families as $familyId) {
            $this->revokeFamily($familyId);
        }

        return count($families);
    }

    /**
     * Every OAuth credential a vendor holds: codes, refresh families and the access
     * tokens they issued. Called whenever access is suspended, blocked or lapsed.
     */
    public function purgeVendor(int $vendorId): int
    {
        $families = DB::table('mcp_oauth_refresh_tokens')
            ->where('vendor_id', $vendorId)
            ->pluck('family_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        foreach ($families as $familyId) {
            $this->revokeFamily($familyId);
        }

        $this->deleteCodesForVendor($vendorId);

        return count($families);
    }

    // ---------------------------------------------------------------------

    /**
     * @return string[]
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
