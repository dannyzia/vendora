<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GenericCourierService
{
    public function create(string $courier, array $data): array
    {
        $base = rtrim((string) setting("multi_courier_{$courier}_base_url"), '/');
        $endpoint = '/' . ltrim((string) setting("multi_courier_{$courier}_send_endpoint", '/orders'), '/');
        $token = trim((string) setting("multi_courier_{$courier}_api_key"));
        if ($base === '' || $token === '') throw new RuntimeException(ucfirst($courier) . ' API is not configured.');

        $payload = [
            'invoice' => $data['invoice'], 'merchant_order_id' => $data['invoice'],
            'name' => $data['name'], 'recipient_name' => $data['name'],
            'phone' => $data['phone'], 'recipient_phone' => $data['phone'],
            'address' => $data['address'], 'recipient_address' => $data['address'],
            'cod_amount' => $data['cod_amount'], 'amount_to_collect' => $data['cod_amount'],
            'weight' => $data['weight'], 'weight_kg' => $data['weight'], 'weight_grams' => (int) round($data['weight'] * 1000), 'quantity' => $data['quantity'], 'note' => $data['note'],
        ];

        $response = Http::acceptJson()->asJson()->withToken($token)->timeout(30)->post($base . $endpoint, $payload);
        if (! $response->successful()) throw new RuntimeException(ucfirst($courier) . ' API error: ' . ($response->json('message') ?: $response->body()));
        return ['payload' => $payload, 'response' => (array) $response->json()];
    }

    public function status(string $courier, string $consignmentId): array
    {
        $base = rtrim((string) setting("multi_courier_{$courier}_base_url"), '/');
        $template = (string) setting("multi_courier_{$courier}_status_endpoint", '/orders/{id}');
        $token = trim((string) setting("multi_courier_{$courier}_api_key"));
        $url = $base . '/' . ltrim(str_replace('{id}', rawurlencode($consignmentId), $template), '/');
        $response = Http::acceptJson()->withToken($token)->timeout(30)->get($url);
        if (! $response->successful()) throw new RuntimeException(ucfirst($courier) . ' status API error: ' . ($response->json('message') ?: $response->body()));
        return (array) $response->json();
    }
}
