<?php

namespace Botble\McpAdminApi\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin array
 */
class ProductInventoryWriteResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        if ($this->resource['dry_run']) {
            return [
                'dry_run' => true,
                'before' => $this->resource['before'],
                'after' => $this->resource['after'],
            ];
        }

        return [
            'dry_run' => false,
            'data' => (new InventoryResource($this->resource['product']))->resolve($request),
        ];
    }
}
