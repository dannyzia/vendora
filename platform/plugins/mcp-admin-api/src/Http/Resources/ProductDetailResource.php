<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Product;
use Illuminate\Http\Request;

/**
 * @mixin Product
 */
class ProductDetailResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'variations' => VariationResource::collection($this->whenLoaded('variations')),
        ]);
    }
}
