<?php

namespace Botble\McpVendorApi\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin array
 */
class HealthResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'status' => 'ok',
            'vendor' => $this->resource['vendor'],
            'store' => $this->resource['store'],
            'token' => $this->resource['token'],
            'capabilities' => $this->resource['capabilities'],
            'counts' => $this->resource['counts'],
            'rate_limits' => $this->resource['rate_limits'],
        ];
    }
}
