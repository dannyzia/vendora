<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Marketplace\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SubscriptionPlan
 */
class SubscriptionPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'is_free' => $this->isFree(),
            'duration' => [
                'value' => (int) $this->duration_value,
                'unit' => $this->duration_unit,
                'is_lifetime' => $this->isLifetime(),
            ],
            'options' => $this->getOptions(),
            'is_default' => (bool) $this->is_default,
            'order' => (int) $this->order,
        ];
    }
}
