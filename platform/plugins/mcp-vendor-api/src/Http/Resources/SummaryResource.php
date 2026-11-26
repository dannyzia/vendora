<?php

namespace Botble\McpVendorApi\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin array
 */
class SummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
