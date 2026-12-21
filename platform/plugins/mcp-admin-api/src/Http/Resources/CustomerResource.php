<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Customer;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'orders_count' => isset($this->orders_count) ? (int) $this->orders_count : 0,
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
