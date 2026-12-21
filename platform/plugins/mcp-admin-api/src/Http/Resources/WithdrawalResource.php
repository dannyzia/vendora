<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Marketplace\Models\Withdrawal;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Withdrawal
 */
class WithdrawalResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $customer = $this->customer;

        // bank_info and images are intentionally never referenced here.
        return [
            'id' => (int) $this->id,
            'customer' => [
                'id' => $customer && $customer->id ? (int) $customer->id : null,
                'name' => $customer && $customer->id ? (string) $customer->name : null,
                'email' => $customer && $customer->id ? $customer->email : null,
            ],
            'amount' => (float) $this->amount,
            'fee' => (float) $this->fee,
            'current_balance' => (float) $this->current_balance,
            'currency' => $this->currency,
            'description' => $this->description,
            'payment_channel' => $this->enumValue($this->payment_channel),
            'status' => $this->enumValue($this->status),
            'transaction_id' => $this->transaction_id,
            'created_at' => $this->dateValue($this->created_at),
            'updated_at' => $this->dateValue($this->updated_at),
        ];
    }
}
