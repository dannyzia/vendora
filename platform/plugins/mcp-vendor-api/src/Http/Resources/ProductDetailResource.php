<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The complete vendor-owned view of one product: every editable column, the tag
 * list, the attribute sets in use and the three product relations. Fields owned by
 * the variation rows are reported as they are stored on the parent; the caller reads
 * the variations themselves through the `variations` key.
 *
 * @mixin Product
 */
class ProductDetailResource extends JsonResource
{
    use SerializesValues;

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
            'slug' => $this->slug,
            'barcode' => $this->barcode,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'length' => $this->length !== null ? (float) $this->length : null,
            'wide' => $this->wide !== null ? (float) $this->wide : null,
            'height' => $this->height !== null ? (float) $this->height : null,
            'video_media' => $this->videoMediaArray(),
            'cost_per_item' => $this->cost_per_item !== null ? (float) $this->cost_per_item : null,
            'tax_id' => $this->tax_id !== null ? (int) $this->tax_id : null,
            'price_includes_tax' => (bool) $this->price_includes_tax,
            'minimum_order_quantity' => $this->minimum_order_quantity !== null ? (int) $this->minimum_order_quantity : null,
            'maximum_order_quantity' => $this->maximum_order_quantity !== null ? (int) $this->maximum_order_quantity : null,
            'specification_table_id' => $this->specification_table_id !== null ? (int) $this->specification_table_id : null,
            'tags' => $this->tagsArray(),
            'attribute_sets' => $this->attributeSetsArray(),
            'related_ids' => $this->relationIds('products'),
            'up_sale_ids' => $this->relationIds('upSales'),
            'cross_sale_ids' => $this->relationIds('crossSales'),
            'variations' => VariationResource::collection($variations)->resolve($request),
        ]);
    }

    /**
     * @return array<int, string>
     */
    protected function videoMediaArray(): array
    {
        $value = $this->resource->getAttribute('video_media');

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function tagsArray(): array
    {
        if (! $this->resource->relationLoaded('tags')) {
            return [];
        }

        return $this->tags
            ->map(fn ($tag): array => [
                'id' => (int) $tag->getKey(),
                'name' => (string) $tag->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function attributeSetsArray(): array
    {
        if (! $this->resource->relationLoaded('productAttributeSets')) {
            return [];
        }

        return $this->productAttributeSets
            ->map(fn ($set): array => [
                'id' => (int) $set->getKey(),
                'title' => (string) $set->title,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, int>
     */
    protected function relationIds(string $relation): array
    {
        if (! $this->resource->relationLoaded($relation)) {
            return [];
        }

        return $this->{$relation}
            ->map(fn ($product): int => (int) $product->getKey())
            ->values()
            ->all();
    }
}
