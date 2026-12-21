<?php

namespace Ashikul\BdSmsGateway\Drivers;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\DTOs\SmsResult;
use Throwable;

class GreenWebDriver extends AbstractDriver
{
    public function key(): string { return 'greenweb'; }

    public function send(SmsMessage $message): SmsResult
    {
        try {
            $response = $this->http()->asForm()->post((string) ($this->setting('endpoint') ?: 'https://api.greenweb.com.bd/api.php?json'), [
                'token' => $this->secret('token'), 'to' => $message->to, 'message' => $message->message, 'json' => 1,
            ]);
            $data = $response->json();
            $data = is_array($data) ? $data : ['raw' => $response->body()];
            $first = isset($data[0]) && is_array($data[0]) ? $data[0] : $data;
            $status = strtoupper((string) ($first['status'] ?? ''));
            $accepted = $response->successful() && ($status === 'SENT' || str_starts_with(trim($response->body()), 'Ok:'));
            $error = (string) ($first['statusmsg'] ?? $first['message'] ?? 'GreenWeb rejected the request.');

            return new SmsResult($accepted, $accepted ? 'sent' : 'failed', (string) ($first['id'] ?? '') ?: null, $accepted ? null : $status, $accepted ? null : $error, $data, $this->key());
        } catch (Throwable $e) { return SmsResult::failed($e->getMessage(), 'connection_error'); }
    }

    public function balance(): ?string
    {
        try {
            $response = $this->http()->get((string) ($this->setting('balance_endpoint') ?: 'https://api.greenweb.com.bd/g_api.php'), ['token' => $this->secret('token'), 'balance' => 1, 'json' => 1]);
            $data = $response->json();
            if (is_array($data)) { return (string) ($data['balance'] ?? $data[0]['balance'] ?? $response->body()); }
            return trim($response->body());
        } catch (Throwable) { return null; }
    }
}
