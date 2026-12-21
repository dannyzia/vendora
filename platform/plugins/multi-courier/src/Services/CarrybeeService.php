<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CarrybeeService
{
    private const PRODUCTION_URL = 'https://developers.carrybee.com';
    private const SANDBOX_URL = 'https://stage-sandbox.carrybee.com';

    public function create(array $data): array
    {
        $credentials = $this->savedCredentials();
        $storeId = $this->resolveStoreId($credentials);

        $location = $this->lookupAddress($credentials, (string) $data['address']);
        $cityId = (int) ($location['city_id'] ?? 0);
        $zoneId = (int) ($location['zone_id'] ?? 0);
        $areaId = (int) ($location['area_id'] ?? 0);

        if ($cityId < 1 || $zoneId < 1) {
            throw new RuntimeException('Carrybee could not match the customer address to a city and zone. Please verify the delivery address.');
        }

        $payload = [
            'store_id' => is_numeric($storeId) ? (int) $storeId : $storeId,
            'merchant_order_id' => (string) $data['invoice'],
            'delivery_type' => max(1, (int) setting('multi_courier_carrybee_delivery_type', 1)),
            'product_type' => max(1, (int) setting('multi_courier_carrybee_product_type', 1)),
            'recipient_phone' => $this->normalizePhone((string) $data['phone']),
            'recipient_name' => (string) $data['name'],
            'recipient_address' => (string) $data['address'],
            'city_id' => $cityId,
            'zone_id' => $zoneId,
            'item_weight' => min(25000, max(1, (int) round(((float) $data['weight']) * 1000))),
            'item_quantity' => max(1, (int) $data['quantity']),
            'collectable_amount' => max(0, (int) round((float) $data['cod_amount'])),
            'product_description' => mb_substr((string) ($data['description'] ?: $data['note'] ?: 'Ecommerce order'), 0, 500),
        ];

        if ($areaId > 0) {
            $payload['area_id'] = $areaId;
        }

        $response = $this->request($credentials)->post('/api/v2/orders', $payload);
        $json = $this->decode($response->status(), $response->body());

        return ['payload' => $payload, 'response' => $json];
    }

    public function status(string $consignmentId): array
    {
        $credentials = $this->savedCredentials();
        $response = $this->request($credentials)->get('/api/v2/orders/' . rawurlencode($consignmentId) . '/details');

        return $this->decode($response->status(), $response->body());
    }

    public function testWithCredentials(array $credentials): array
    {
        $credentials = $this->normalizeCredentials($credentials);
        $citiesResponse = $this->request($credentials)->get('/api/v2/cities');
        $cities = $this->decode($citiesResponse->status(), $citiesResponse->body());

        $storesResponse = $this->request($credentials)->get('/api/v2/stores');
        $stores = $this->decode($storesResponse->status(), $storesResponse->body());
        $storeRows = Arr::get($stores, 'data.stores', Arr::get($stores, 'stores', Arr::get($stores, 'data', [])));
        if (! is_array($storeRows)) {
            $storeRows = [];
        }

        $firstStore = collect($storeRows)->first(fn ($store) => is_array($store) && ! empty($store['id']));

        return [
            'cities' => $cities,
            'store_id' => is_array($firstStore) ? (string) ($firstStore['id'] ?? '') : '',
            'store_name' => is_array($firstStore) ? (string) ($firstStore['name'] ?? $firstStore['store_name'] ?? 'Carrybee Store') : '',
            'stores_count' => count($storeRows),
        ];
    }


    private function resolveStoreId(array $credentials): string
    {
        $saved = trim((string) setting('multi_courier_carrybee_store_id'));
        if ($saved !== '') {
            return $saved;
        }

        $storesResponse = $this->request($credentials)->get('/api/v2/stores');
        $stores = $this->decode($storesResponse->status(), $storesResponse->body());
        $storeRows = Arr::get($stores, 'data.stores', Arr::get($stores, 'stores', Arr::get($stores, 'data', [])));
        if (! is_array($storeRows)) {
            $storeRows = [];
        }

        $firstStore = collect($storeRows)->first(fn ($store) => is_array($store) && ! empty($store['id']));
        $storeId = is_array($firstStore) ? trim((string) ($firstStore['id'] ?? '')) : '';
        if ($storeId === '') {
            throw new RuntimeException('Carrybee credentials are valid, but no pickup store was found. Create a pickup store in Carrybee Merchant first.');
        }

        setting()->set('multi_courier_carrybee_store_id', $storeId)->save();

        return $storeId;
    }

    private function lookupAddress(array $credentials, string $address): array
    {
        $response = $this->request($credentials)->post('/api/v2/address-details', ['query' => $address]);
        $json = $this->decode($response->status(), $response->body());
        $data = Arr::get($json, 'data', []);

        return is_array($data) ? $data : [];
    }

    private function request(array $credentials): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withHeaders([
                'Client-ID' => $credentials['client_id'],
                'Client-Secret' => $credentials['client_secret'],
                'Client-Context' => $credentials['client_context'],
            ])
            ->baseUrl($credentials['base_url'])
            ->timeout(30);
    }

    private function savedCredentials(): array
    {
        return $this->normalizeCredentials([
            'client_id' => setting('multi_courier_carrybee_client_id'),
            'client_secret' => setting('multi_courier_carrybee_client_secret'),
            'client_context' => setting('multi_courier_carrybee_client_context'),
            'environment' => setting('multi_courier_carrybee_environment', 'production'),
        ]);
    }

    private function normalizeCredentials(array $credentials): array
    {
        $environment = ($credentials['environment'] ?? 'production') === 'sandbox' ? 'sandbox' : 'production';
        $clientId = trim((string) ($credentials['client_id'] ?? ''));
        $clientSecret = trim((string) ($credentials['client_secret'] ?? ''));
        $clientContext = trim((string) ($credentials['client_context'] ?? ''));

        if ($clientId === '' || $clientSecret === '' || $clientContext === '') {
            throw new RuntimeException('Carrybee Client ID, Client Secret and Client Context are required.');
        }

        return [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'client_context' => $clientContext,
            'environment' => $environment,
            'base_url' => $environment === 'sandbox' ? self::SANDBOX_URL : self::PRODUCTION_URL,
        ];
    }

    private function decode(int $status, string $body): array
    {
        $json = json_decode($body, true);
        if (! is_array($json)) {
            throw new RuntimeException('Carrybee returned an invalid JSON response.');
        }

        if ($status >= 400 || ! empty($json['error']) || (array_key_exists('status', $json) && $json['status'] === false) || ! empty($json['errors'])) {
            $message = trim((string) ($json['message'] ?? $json['error_description'] ?? 'Carrybee API error'));
            $details = [];
            if (! empty($json['errors']) && is_array($json['errors'])) {
                foreach ($json['errors'] as $field => $errors) {
                    $details[] = ucfirst(str_replace('_', ' ', (string) $field)) . ': ' . (is_array($errors) ? implode(', ', $errors) : $errors);
                }
            }
            if ($details !== []) {
                $message .= ' (' . implode(' | ', $details) . ')';
            }
            throw new RuntimeException($message);
        }

        return $json;
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: $phone;
        if (str_starts_with($digits, '880') && strlen($digits) > 11) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }
}
