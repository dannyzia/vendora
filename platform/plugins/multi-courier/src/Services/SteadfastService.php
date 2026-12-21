<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SteadfastService
{
    private function client(): PendingRequest
    {
        $key = trim((string) setting('multi_courier_steadfast_api_key'));
        $secret = trim((string) setting('multi_courier_steadfast_secret_key'));

        if ($key === '' || $secret === '') {
            throw new RuntimeException('Steadfast API Key and Secret Key are required. Save both credentials first.');
        }

        return Http::acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(2, 500, throw: false)
            ->withHeaders([
                'Api-Key' => $key,
                'Secret-Key' => $secret,
                'Content-Type' => 'application/json',
            ]);
    }

    private function base(): string
    {
        return rtrim((string) setting('multi_courier_steadfast_base_url', 'https://portal.packzy.com/api/v1'), '/');
    }

    public function create(array $data): array
    {
        $payload = [
            'invoice' => $data['invoice'],
            'recipient_name' => mb_substr((string) $data['name'], 0, 100),
            'recipient_phone' => (string) $data['phone'],
            'recipient_address' => mb_substr((string) $data['address'], 0, 250),
            'cod_amount' => round((float) $data['cod_amount'], 2),
            'note' => mb_substr((string) ($data['note'] ?? ''), 0, 500),
        ];

        $response = $this->client()->post($this->base() . '/create_order', $payload);
        $json = $this->json($response);

        if (! $response->successful()) {
            throw new RuntimeException('Steadfast order creation failed: ' . $this->errorMessage($json, $response->body()));
        }

        // Steadfast may return HTTP 200 for a rejected API request. A real success
        // must contain status 200 and a consignment ID.
        $apiStatus = (int) ($json['status'] ?? 0);
        $consignmentId = Arr::get($json, 'consignment.consignment_id');

        if ($apiStatus !== 200 || empty($consignmentId)) {
            throw new RuntimeException('Steadfast rejected the order: ' . $this->errorMessage($json, $response->body()));
        }

        return ['payload' => $payload, 'response' => $json];
    }

    public function status(string $consignmentId): array
    {
        $response = $this->client()->get($this->base() . '/status_by_cid/' . urlencode($consignmentId));
        $json = $this->json($response);

        if (! $response->successful() || (isset($json['status']) && is_numeric($json['status']) && (int) $json['status'] >= 400)) {
            throw new RuntimeException('Steadfast status request failed: ' . $this->errorMessage($json, $response->body()));
        }

        return $json;
    }

    public function testConnection(): array
    {
        $response = $this->client()->get($this->base() . '/get_balance');
        $json = $this->json($response);

        if (! $response->successful()) {
            throw new RuntimeException('Steadfast connection failed: ' . $this->errorMessage($json, $response->body()));
        }

        return $json;
    }

    private function json(Response $response): array
    {
        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function errorMessage(array $json, string $fallback): string
    {
        $errors = $json['errors'] ?? null;
        if (is_array($errors)) {
            $flattened = collect($errors)->flatten()->filter()->implode(' ');
            if ($flattened !== '') {
                return $flattened;
            }
        }

        return trim((string) ($json['message'] ?? $json['error'] ?? mb_substr(strip_tags($fallback), 0, 1000))) ?: 'Unknown API response.';
    }
}
