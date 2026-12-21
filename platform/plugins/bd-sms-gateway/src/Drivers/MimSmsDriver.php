<?php

namespace Ashikul\BdSmsGateway\Drivers;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\DTOs\SmsResult;
use Throwable;

class MimSmsDriver extends AbstractDriver
{
    public function key(): string
    {
        return 'mimsms';
    }

    public function send(SmsMessage $message): SmsResult
    {
        try {
            $payload = [
                'UserName' => (string) $this->setting('username'),
                'Apikey' => (string) $this->secret('api_key'),
                'MobileNumber' => $message->to,
                'Message' => $message->message,
                'SenderName' => (string) ($message->senderId ?: $this->setting('sender_id')),
                'TransactionType' => $message->type === 'promotional' ? 'P' : 'T',
            ];

            $endpoint = (string) ($this->setting('endpoint') ?: 'https://api.mimsms.com/api/SmsSending/SMS');
            $response = $this->http()->post($endpoint, $payload);
            $data = $response->json();
            $data = is_array($data) ? $data : ['raw' => $response->body()];
            $statusCode = (string) ($data['statusCode'] ?? $data['StatusCode'] ?? $response->status());
            $resultText = (string) ($data['responseResult'] ?? $data['ResponseResult'] ?? $data['message'] ?? '');
            $transactionId = $data['trxnId']
                ?? $data['TrxnId']
                ?? $data['transactionId']
                ?? $data['data']['trxnId']
                ?? null;
            $accepted = $response->successful()
                && ($statusCode === '200'
                    || str_contains(strtolower($resultText), 'success')
                    || str_contains(strtolower($resultText), 'submitted'));

            return new SmsResult(
                accepted: $accepted,
                status: $accepted ? 'accepted' : 'failed',
                messageId: $transactionId ? (string) $transactionId : null,
                errorCode: $accepted ? null : $statusCode,
                errorMessage: $accepted ? null : ($resultText ?: 'MiMSMS rejected the request.'),
                response: $data,
                gateway: $this->key(),
            );
        } catch (Throwable $exception) {
            return SmsResult::failed($exception->getMessage(), 'connection_error');
        }
    }

    public function balance(): ?string
    {
        try {
            $endpoint = (string) ($this->setting('balance_endpoint') ?: 'https://api.mimsms.com/api/SmsSending/balanceCheck');
            $response = $this->http()->post($endpoint, [
                'UserName' => (string) $this->setting('username'),
                'Apikey' => (string) $this->secret('api_key'),
            ]);
            $data = $response->json();

            if (! is_array($data)) {
                return null;
            }

            $balance = $data['balance']
                ?? $data['Balance']
                ?? $data['responseResult']
                ?? $data['data']['balance']
                ?? null;

            return $balance !== null ? (string) $balance : null;
        } catch (Throwable) {
            return null;
        }
    }
}
