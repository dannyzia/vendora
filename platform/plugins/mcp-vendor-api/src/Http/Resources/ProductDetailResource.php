<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Ecommerce\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $variations = $this->resource->relationLoaded('variations')
            ? $this->variations->map(fn ($variation) => $variation->product)
                ->filter()
                ->values()
            : [];

        return array_merge((new ProductResource($this->resource))->toArray($request), [
            'description' => $this->description,
            'content' => $this->content,
            'barcode' => $this->barcode,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'length' => $this->length !== null ? (float) $this->length : null,
            'wide' => $this->wide !== null ? (float) $this->wide : null,
            'height' => $this->height !== null ? (float) $this->height : null,
            'variations' => VariationResource::collection($variations)->resolve($request),
        ]);
    }
}
