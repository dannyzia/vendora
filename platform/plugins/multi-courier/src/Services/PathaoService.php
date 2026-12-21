<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PathaoService
{
    private const TOKEN_CACHE_KEY = 'multi_courier_pathao_token';

    private function base(): string
    {
        return rtrim((string) setting('multi_courier_pathao_base_url', 'https://api-hermes.pathao.com/aladdin/api/v1'), '/');
    }

    private function token(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && trim($cached) !== '') {
            return trim($cached);
        }

        $clientId = trim((string) setting('multi_courier_pathao_client_id'));
        $clientSecret = trim((string) setting('multi_courier_pathao_client_secret'));
        $username = trim((string) setting('multi_courier_pathao_username'));
        $password = (string) setting('multi_courier_pathao_password');

        if ($clientId === '' || $clientSecret === '' || $username === '' || $password === '') {
            throw new RuntimeException('Pathao Client ID, Client Secret, Username and Password are required.');
        }

        $payload = [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'username' => $username,
            'password' => $password,
            'grant_type' => 'password',
        ];

        $response = Http::acceptJson()
            ->asJson()
            ->timeout(30)
            ->post($this->base() . '/issue-token', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Pathao token request failed: ' . $this->errorMessage($response->json(), $response->body()));
        }

        $token = $response->json('access_token')
            ?: $response->json('data.access_token')
            ?: $response->json('token');

        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Pathao token response did not contain an access token.');
        }

        $expiresIn = (int) ($response->json('expires_in') ?: $response->json('data.expires_in') ?: 3600);
        $ttl = max(300, $expiresIn - 120);
        Cache::put(self::TOKEN_CACHE_KEY, trim($token), now()->addSeconds($ttl));

        return trim($token);
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout(30)->retry(1, 500)->withToken($this->token());
    }

    public function clearToken(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
    }

    public function testConnection(): array
    {
        $this->clearToken();
        $token = $this->token();
        $store = $this->firstStore();

        return [
            'connected' => true,
            'token_received' => $token !== '',
            'store_id' => (int) ($store['store_id'] ?? $store['id'] ?? 0),
            'store_name' => (string) ($store['store_name'] ?? $store['name'] ?? 'Pathao Store'),
        ];
    }

    public function testWithCredentials(array $credentials): array
    {
        $base = rtrim((string) ($credentials['base_url'] ?? ''), '/');
        $payload = [
            'client_id' => trim((string) ($credentials['client_id'] ?? '')),
            'client_secret' => trim((string) ($credentials['client_secret'] ?? '')),
            'username' => trim((string) ($credentials['username'] ?? '')),
            'password' => (string) ($credentials['password'] ?? ''),
            'grant_type' => 'password',
        ];

        if ($base === '' || in_array('', [$payload['client_id'], $payload['client_secret'], $payload['username'], $payload['password']], true)) {
            throw new RuntimeException('Pathao credentials are incomplete.');
        }

        $tokenResponse = Http::acceptJson()->asJson()->timeout(30)->post($base . '/issue-token', $payload);
        if (! $tokenResponse->successful()) {
            throw new RuntimeException('Pathao token request failed: ' . $this->errorMessage($tokenResponse->json(), $tokenResponse->body()));
        }

        $token = $tokenResponse->json('access_token')
            ?: $tokenResponse->json('data.access_token')
            ?: $tokenResponse->json('token');

        if (! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Pathao token response did not contain an access token.');
        }

        $storesResponse = Http::acceptJson()->asJson()->timeout(30)->withToken(trim($token))->get($base . '/stores');
        if (! $storesResponse->successful()) {
            throw new RuntimeException('Pathao store lookup failed: ' . $this->errorMessage($storesResponse->json(), $storesResponse->body()));
        }

        $json = $storesResponse->json() ?: [];
        $stores = $json['data']['data'] ?? $json['data'] ?? $json['stores'] ?? [];
        $store = is_array($stores) && isset($stores['store_id']) ? $stores : (is_array($stores) ? ($stores[0] ?? null) : null);

        if (! is_array($store)) {
            throw new RuntimeException('No Pathao store was found. Create and approve a store in Pathao Merchant, then try again.');
        }

        $storeId = (int) ($store['store_id'] ?? $store['id'] ?? 0);
        if ($storeId < 1) {
            throw new RuntimeException('Pathao store response did not contain a valid Store ID.');
        }

        return [
            'connected' => true,
            'store_id' => $storeId,
            'store_name' => (string) ($store['store_name'] ?? $store['name'] ?? 'Pathao Store'),
        ];
    }

    private function firstStore(): array
    {
        $response = $this->client()->get($this->base() . '/stores');
        if (! $response->successful()) {
            if ($response->status() === 401) {
                $this->clearToken();
            }
            throw new RuntimeException('Pathao store lookup failed: ' . $this->errorMessage($response->json(), $response->body()));
        }

        $json = $response->json() ?: [];
        $stores = $json['data']['data'] ?? $json['data'] ?? $json['stores'] ?? [];

        if (is_array($stores) && isset($stores['store_id'])) {
            return $stores;
        }

        $first = is_array($stores) ? ($stores[0] ?? null) : null;
        if (! is_array($first)) {
            throw new RuntimeException('No Pathao store was found. Create and approve a store in Pathao Merchant, then try again.');
        }

        return $first;
    }

    private function resolveStoreId(): int
    {
        $saved = (int) setting('multi_courier_pathao_store_id');
        if ($saved > 0) {
            return $saved;
        }

        $store = $this->firstStore();
        $storeId = (int) ($store['store_id'] ?? $store['id'] ?? 0);

        if ($storeId < 1) {
            throw new RuntimeException('Pathao store response did not contain a valid store ID.');
        }

        setting()->set('multi_courier_pathao_store_id', $storeId)->save();

        return $storeId;
    }

    public function create(array $data): array
    {
        $weight = round((float) ($data['weight'] ?? setting('multi_courier_default_weight', 0.5)), 3);
        if ($weight < 0.001 || $weight > 200) {
            throw new RuntimeException('Pathao item weight must be between 0.001 and 200 kg. Calculated weight: ' . $weight . ' kg.');
        }

        $payload = [
            'store_id' => $this->resolveStoreId(),
            'merchant_order_id' => $data['invoice'],
            'recipient_name' => $data['name'],
            'recipient_phone' => $data['phone'],
            'recipient_address' => $data['address'],
            'delivery_type' => (int) setting('multi_courier_pathao_delivery_type', 48),
            'item_type' => (int) setting('multi_courier_pathao_item_type', 2),
            'special_instruction' => $data['note'] ?? '',
            'item_quantity' => (int) ($data['quantity'] ?? 1),
            'item_weight' => $weight,
            'amount_to_collect' => (float) $data['cod_amount'],
            'item_description' => $data['description'] ?? 'Ecommerce order',
        ];

        $response = $this->client()->post($this->base() . '/orders', $payload);
        if (! $response->successful()) {
            if ($response->status() === 401) {
                $this->clearToken();
            }
            throw new RuntimeException('Pathao order creation failed: ' . $this->errorMessage($response->json(), $response->body()));
        }

        return ['payload' => $payload, 'response' => $response->json() ?: []];
    }

    public function status(string $consignmentId): array
    {
        $response = $this->client()->get($this->base() . '/orders/' . urlencode($consignmentId) . '/info');
        if (! $response->successful()) {
            if ($response->status() === 401) {
                $this->clearToken();
            }
            throw new RuntimeException('Pathao status request failed: ' . $this->errorMessage($response->json(), $response->body()));
        }

        return $response->json() ?: [];
    }

    private function errorMessage(?array $json, string $fallback): string
    {
        $errors = $json['errors'] ?? null;
        if (is_array($errors)) {
            $messages = [];
            array_walk_recursive($errors, function ($value) use (&$messages): void {
                if (is_string($value) && trim($value) !== '') {
                    $messages[] = trim($value);
                }
            });
            if ($messages !== []) {
                return implode(' ', array_unique($messages));
            }
        }

        return (string) ($json['message'] ?? $json['error_description'] ?? $json['error'] ?? mb_substr($fallback, 0, 1000));
    }
}
