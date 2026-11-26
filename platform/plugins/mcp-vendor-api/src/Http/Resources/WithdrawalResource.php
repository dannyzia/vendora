<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Marketplace\Models\Withdrawal;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * bank_info and proof images are deliberately never serialized.
 *
 * @mixin Withdrawal
 */
class WithdrawalResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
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
