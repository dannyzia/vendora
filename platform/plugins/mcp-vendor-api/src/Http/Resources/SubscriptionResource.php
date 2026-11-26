<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VendorSubscription
 */
class SubscriptionResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'plan_id' => $this->subscription_plan_id !== null ? (int) $this->subscription_plan_id : null,
            'plan_name' => $this->planName(),
            'status' => $this->enumValue($this->status),
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'starts_at' => $this->dateValue($this->starts_at),
            'ends_at' => $this->dateValue($this->ends_at),
            'auto_renew' => (bool) $this->auto_renew,
            'is_active' => $this->isActive(),
            'is_lifetime' => $this->isLifetime(),
            'days_until_expiry' => $this->daysUntilExpiry(),
            'options' => $this->plan_data['options'] ?? [],
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
