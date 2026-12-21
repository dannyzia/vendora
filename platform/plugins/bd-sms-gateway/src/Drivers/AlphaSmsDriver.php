<?php

namespace Ashikul\BdSmsGateway\Drivers;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\DTOs\SmsResult;
use Throwable;

class AlphaSmsDriver extends AbstractDriver
{
    public function key(): string { return 'alpha'; }

    public function send(SmsMessage $message): SmsResult
    {
        try {
            $payload = ['api_key' => $this->secret('api_key'), 'msg' => $message->message, 'to' => $message->to];
            $sender = $message->senderId ?: $this->setting('sender_id');
            if ($sender) { $payload['sender_id'] = $sender; }
            $response = $this->http()->asForm()->post((string) ($this->setting('endpoint') ?: 'https://api.sms.net.bd/sendsms'), $payload);
            $data = $response->json();
            $data = is_array($data) ? $data : ['raw' => $response->body()];
            $error = (int) ($data['error'] ?? -1);
            $accepted = $response->successful() && $error === 0;

            return new SmsResult($accepted, $accepted ? 'accepted' : 'failed', isset($data['data']['request_id']) ? (string) $data['data']['request_id'] : null, (string) $error, $accepted ? null : (string) ($data['msg'] ?? 'Alpha SMS rejected the request.'), $data, $this->key());
        } catch (Throwable $e) { return SmsResult::failed($e->getMessage(), 'connection_error'); }
    }

    public function balance(): ?string
    {
        try {
            $response = $this->http()->get((string) ($this->setting('balance_endpoint') ?: 'https://api.sms.net.bd/user/balance/'), ['api_key' => $this->secret('api_key')]);
            $data = $response->json();
            return isset($data['data']['balance']) ? (string) $data['data']['balance'] : null;
        } catch (Throwable) { return null; }
    }
}
