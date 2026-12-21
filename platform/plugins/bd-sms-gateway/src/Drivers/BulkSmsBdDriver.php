<?php

namespace Ashikul\BdSmsGateway\Drivers;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\DTOs\SmsResult;
use Throwable;

class BulkSmsBdDriver extends AbstractDriver
{
    public function key(): string { return 'bulksmsbd'; }

    public function send(SmsMessage $message): SmsResult
    {
        try {
            $payload = [
                'api_key' => $this->secret('api_key'),
                'type' => preg_match('/[^\x00-\x7F]/u', $message->message) ? 'unicode' : 'text',
                'number' => $message->to,
                'senderid' => $message->senderId ?: $this->setting('sender_id'),
                'message' => $message->message,
            ];
            $response = $this->http()->asForm()->post((string) ($this->setting('endpoint') ?: 'https://bulksmsbd.net/api/smsapi'), $payload);
            $data = $response->json();
            $data = is_array($data) ? $data : ['raw' => $response->body()];
            $code = (int) ($data['response_code'] ?? $data['code'] ?? 0);
            $accepted = $response->successful() && ($code === 202 || ($data['success'] ?? false) === true || str_contains(strtolower($response->body()), 'submitted'));

            return new SmsResult($accepted, $accepted ? 'accepted' : 'failed', (string) ($data['message_id'] ?? $data['id'] ?? '') ?: null, (string) $code ?: null, $accepted ? null : (string) ($data['error_message'] ?? $data['message'] ?? 'BulkSMSBD rejected the request.'), $data, $this->key());
        } catch (Throwable $e) {
            return SmsResult::failed($e->getMessage(), 'connection_error');
        }
    }

    public function balance(): ?string
    {
        try {
            $response = $this->http()->get((string) ($this->setting('balance_endpoint') ?: 'https://bulksmsbd.net/api/getBalanceApi'), ['api_key' => $this->secret('api_key')]);
            $data = $response->json();
            return is_array($data) ? (string) ($data['balance'] ?? $data['amount'] ?? $response->body()) : trim($response->body());
        } catch (Throwable) { return null; }
    }
}
