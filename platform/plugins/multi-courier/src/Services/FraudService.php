<?php

namespace Ashikul\MultiCourier\Services;

use Ashikul\MultiCourier\Models\FraudCheck;
use Ashikul\MultiCourier\Support\Phone;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FraudService
{
    public function check(string $phone, ?int $orderId = null): FraudCheck
    {
        $phone = Phone::normalize($phone);
        if (! Phone::validBd($phone)) {
            throw new RuntimeException('Invalid Bangladeshi mobile number. Use an 11-digit number such as 017XXXXXXXX.');
        }

        $url = trim((string) setting('multi_courier_fraud_url', 'https://api.bdcourier.com/courier-check'));
        $token = trim((string) setting('multi_courier_fraud_token'));

        if ($url === '' || $token === '') {
            throw new RuntimeException('BD Courier API URL or API key is not configured.');
        }

        $response = Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->timeout(30)
            ->retry(1, 500, throw: false)
            ->post($url, ['phone' => $phone]);

        $raw = $response->json();
        if (! is_array($raw)) {
            throw new RuntimeException('BD Courier returned invalid JSON: ' . mb_substr(strip_tags($response->body()), 0, 500));
        }

        if (! $response->successful() || strtolower((string) ($raw['status'] ?? '')) !== 'success') {
            throw new RuntimeException('BD Courier API request failed: ' . (string) ($raw['message'] ?? $raw['error'] ?? mb_substr($response->body(), 0, 500)));
        }

        $summary = Arr::get($raw, 'data.summary', []);
        if (! is_array($summary)) {
            $summary = [];
        }

        $total = (int) ($summary['total_parcel'] ?? $summary['total'] ?? 0);
        $success = (int) ($summary['success_parcel'] ?? $summary['success'] ?? 0);
        $cancel = (int) ($summary['cancelled_parcel'] ?? $summary['cancel_parcel'] ?? $summary['cancel'] ?? max(0, $total - $success));
        $rate = (float) ($summary['success_ratio'] ?? $raw['success_ratio'] ?? ($total > 0 ? round(($success / $total) * 100, 2) : 0));
        $risk = strtolower((string) ($raw['risk_level'] ?? Arr::get($raw, 'risk_verdict.level', $total === 0 ? 'new' : 'unknown')));

        if ($total === 0 && $success === 0 && $cancel === 0 && ! array_key_exists('summary', (array) Arr::get($raw, 'data', []))) {
            throw new RuntimeException('BD Courier returned a success response, but no summary data was found. Raw response was not saved as a valid report.');
        }

        return FraudCheck::query()->create([
            'order_id' => $orderId,
            'phone' => (string) ($raw['phone'] ?? $phone),
            'total' => $total,
            'success' => $success,
            'cancel' => $cancel,
            'success_rate' => $rate,
            'risk' => $risk,
            'breakdown' => $this->normalizeBreakdown($raw),
            'raw_response' => $raw,
        ]);
    }

    /**
     * Convert different BD Courier response layouts into a stable array used by the admin UI.
     * Each row contains: courier, total, success, cancel.
     */
    private function normalizeBreakdown(array $raw): array
    {
        $data = Arr::get($raw, 'data', []);
        if (! is_array($data)) {
            return [];
        }

        unset($data['summary']);
        $rows = [];

        $append = static function (array &$rows, string $name, array $values): void {
            $name = trim($name);
            if ($name === '') {
                return;
            }

            $total = (int) ($values['total_parcel'] ?? $values['total_orders'] ?? $values['total'] ?? $values['parcel_count'] ?? 0);
            $success = (int) ($values['success_parcel'] ?? $values['delivered_parcel'] ?? $values['success_orders'] ?? $values['success'] ?? $values['delivered'] ?? 0);
            $cancel = (int) ($values['cancelled_parcel'] ?? $values['canceled_parcel'] ?? $values['cancel_orders'] ?? $values['cancel'] ?? $values['cancelled'] ?? $values['canceled'] ?? max(0, $total - $success));

            $rows[] = [
                'courier' => $name,
                'total' => $total,
                'success' => $success,
                'cancel' => $cancel,
            ];
        };

        foreach ($data as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            // A list of courier records.
            if (array_is_list($value)) {
                foreach ($value as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $name = (string) ($item['courier_name'] ?? $item['courier'] ?? $item['name'] ?? $item['provider'] ?? '');
                    if ($name !== '') {
                        $append($rows, $name, $item);
                    }
                }
                continue;
            }

            // A named courier object, e.g. data.pathao / data.steadfast.
            $name = (string) ($value['courier_name'] ?? $value['courier'] ?? $value['name'] ?? $value['provider'] ?? $key);
            $append($rows, $name, $value);
        }

        // Remove duplicate courier rows while keeping the most informative one.
        $unique = [];
        foreach ($rows as $row) {
            $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', $row['courier']));
            if ($key === '') {
                continue;
            }
            if (! isset($unique[$key]) || $row['total'] > $unique[$key]['total']) {
                $unique[$key] = $row;
            }
        }

        return array_values($unique);
    }
}
