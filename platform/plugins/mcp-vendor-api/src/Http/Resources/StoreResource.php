<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Marketplace\Models\Store;
use Botble\McpVendorApi\Support\SerializesValues;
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
        $vendorInfo = $this->vendorInfo ?? null;

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'slug' => $this->slug ?? null,
            'email' => $this->email,
            'phone' => $this->phone,
            'company' => $this->company,
            'address' => $this->address,
            'country' => $this->country,
            'state' => $this->state,
            'city' => $this->city,
            'zip_code' => $this->zip_code,
            'description' => $this->description,
            'logo' => $this->logo,
            'logo_square' => $this->logo_square,
            'cover_image' => $this->cover_image,
            'status' => $this->enumValue($this->status),
            'is_verified' => (bool) $this->is_verified,
            'vacation_mode' => (bool) $this->vacation_mode,
            'vacation_message' => $this->vacation_message,
            'vendor_info' => $vendorInfo ? [
                'balance' => (float) $vendorInfo->balance,
                'total_fee' => (float) $vendorInfo->total_fee,
                'total_revenue' => (float) $vendorInfo->total_revenue,
            ] : null,
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
