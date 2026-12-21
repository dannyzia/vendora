<?php

namespace Ashikul\BdSmsGateway\Drivers;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\DTOs\SmsResult;
use Ashikul\BdSmsGateway\Services\UrlGuard;
use Illuminate\Support\Arr;
use Throwable;

class GenericHttpDriver extends AbstractDriver
{
    public function key(): string { return 'generic'; }

    public function send(SmsMessage $message): SmsResult
    {
        try {
            $endpoint = (string) $this->setting('endpoint');
            app(UrlGuard::class)->assertSafeHttps($endpoint);

            $payload = $this->staticParameters();
            $payload[(string) $this->setting('phone_field', 'to')] = $message->to;
            $payload[(string) $this->setting('message_field', 'message')] = $message->message;
            $apiField = (string) $this->setting('api_key_field', 'api_key');
            if ($apiField !== '') { $payload[$apiField] = $this->secret('api_key'); }
            $sender = $message->senderId ?: $this->setting('sender_id');
            $senderField = (string) $this->setting('sender_field', 'sender_id');
            if ($sender && $senderField !== '') { $payload[$senderField] = $sender; }

            $request = $this->http();
            $headerName = trim((string) $this->setting('auth_header'));
            if ($headerName !== '') { $request = $request->withHeaders([$headerName => (string) $this->secret('auth_header_value')]); }

            $method = strtoupper((string) $this->setting('method', 'POST'));
            $payloadType = (string) $this->setting('payload_type', 'form');
            $response = $method === 'GET'
                ? $request->get($endpoint, $payload)
                : ($payloadType === 'json' ? $request->post($endpoint, $payload) : $request->asForm()->post($endpoint, $payload));

            $data = $response->json();
            $data = is_array($data) ? $data : ['raw' => mb_substr($response->body(), 0, 10000)];
            $successPath = (string) $this->setting('success_path');
            $successValue = (string) $this->setting('success_value', 'success');
            $actual = $successPath !== '' ? Arr::get($data, $successPath) : null;
            $accepted = $response->successful() && ($successPath === '' || strtolower((string) $actual) === strtolower($successValue));
            $messageId = Arr::get($data, (string) $this->setting('message_id_path', 'data.id'));
            $error = Arr::get($data, (string) $this->setting('error_path', 'message'));

            return new SmsResult($accepted, $accepted ? 'accepted' : 'failed', $messageId ? (string) $messageId : null, null, $accepted ? null : (string) ($error ?: 'The custom gateway rejected the request.'), $data, $this->key());
        } catch (Throwable $e) { return SmsResult::failed($e->getMessage(), 'connection_error'); }
    }

    private function staticParameters(): array
    {
        $raw = trim((string) $this->setting('static_parameters'));
        if ($raw === '') { return []; }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
}
