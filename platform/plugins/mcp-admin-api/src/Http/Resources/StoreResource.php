<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Store
 */
class StoreResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $customer = $this->customer;
        $vendorInfo = $this->vendor_info ?? null;

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->enumValue($this->status),
            'vendor' => $customer && $customer->id ? [
                'id' => (int) $customer->id,
                'name' => (string) $customer->name,
                'email' => $customer->email,
            ] : null,
            'vendor_info' => $vendorInfo ? [
                'balance' => (float) $vendorInfo->balance,
                'total_fee' => (float) $vendorInfo->total_fee,
                'total_revenue' => (float) $vendorInfo->total_revenue,
            ] : null,
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
