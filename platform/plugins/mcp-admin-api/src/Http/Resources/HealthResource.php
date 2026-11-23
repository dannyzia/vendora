<?php

namespace Botble\McpAdminApi\Http\Resources;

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
            'admin' => $this->resource['admin'],
            'token' => $this->resource['token'],
            'capabilities' => $this->resource['capabilities'],
            'permissions' => $this->resource['permissions'],
            'rate_limits' => $this->resource['rate_limits'],
        ];
    }
}
