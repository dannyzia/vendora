<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductAttributeSet;
use Botble\Ecommerce\Models\ProductTag;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Support\SerializesValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * Read-only catalog lookups (attribute sets, tags) and the two product relations a
 * vendor owns: the tag list and the related / up-sell / cross-sell lists.
 *
 * Attribute values are platform-wide, so they are readable but never writable from
 * a vendor token. Tag names are platform-wide too, but the dashboard lets vendors
 * create them implicitly, so a tag that does not exist yet is created here as well.
 * Every product id in a write is resolved against the authenticated store first.
 */
class CatalogController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;
    use SerializesValues;

    /**
     * Attribute sets with their values. These are the only legal values for the
     * attribute_ids of vendor_manage_variations.
     */
    public function attributes(): JsonResponse
    {
        $sets = ProductAttributeSet::query()
            ->with(['attributes' => fn ($query) => $query->oldest('order')])
            ->oldest('order')
            ->get()
            ->map(fn (ProductAttributeSet $set): array => [
                'id' => (int) $set->getKey(),
                'title' => (string) $set->title,
                'slug' => $set->slug,
                'display_layout' => $set->display_layout,
                'status' => $this->enumValue($set->status),
                'attributes' => $set->attributes->map(fn ($attribute): array => [
                    'id' => (int) $attribute->getKey(),
                    'title' => (string) $attribute->title,
                    'slug' => $attribute->slug,
                    'color' => $attribute->color,
                    'image' => $attribute->image,
                    'is_default' => (bool) $attribute->is_default,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return $this->dataResponse($sets);
    }

    public function tags(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = ProductTag::query()->where('status', BaseStatusEnum::PUBLISHED);

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where('name', 'like', '%'.$search.'%');
        }

        $tags = $query
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return $this->dataResponse([
            'data' => $tags->getCollection()
                ->map(fn (ProductTag $tag): array => [
                    'id' => (int) $tag->getKey(),
                    'name' => (string) $tag->name,
                    'slug' => $tag->slug,
                    'description' => $tag->description,
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $tags->currentPage(),
                'last_page' => $tags->lastPage(),
                'per_page' => $tags->perPage(),
                'total' => $tags->total(),
            ],
        ]);
    }

    /**
     * Replace the tag list of one product. Names are matched case-sensitively and a
     * missing name is created, exactly as the vendor dashboard does.
     */
    public function updateTags(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $product = $this->productFor($store, $id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        $validated = $request->validate([
            'tags' => ['present', 'array', 'max:20'],
            'tags.*' => ['string', 'max:120'],
        ]);

        $names = collect($validated['tags'])
            ->map(fn ($name): string => trim((string) $name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique()
            ->values();

        $tagIds = DB::transaction(function () use ($names, $product): array {
            $ids = [];

            foreach ($names as $name) {
                $tag = ProductTag::query()->where('name', $name)->first();

                if (! $tag) {
                    $tag = new ProductTag;
                    $tag->name = $name;
                    $tag->status = BaseStatusEnum::PUBLISHED;
                    $tag->save();
                }

                $ids[] = $tag->getKey();
            }

            $product->tags()->sync($ids);

            return $ids;
        });

        return $this->dataResponse([
            'id' => $product->getKey(),
            'tag_ids' => array_map('intval', $tagIds),
            'tags' => $names->all(),
        ]);
    }

    /**
     * Replace the related / up-sale / cross-sale lists of one product. Only the lists
     * present in the payload change; an empty array clears that list. Every id must be
     * a simple (non-variation) product of the same store and never the product itself.
     */
    public function updateRelations(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $product = $this->productFor($store, $id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        $validated = $request->validate([
            'related_ids' => ['sometimes', 'array', 'max:20'],
            'related_ids.*' => ['integer', 'min:1'],
            'up_sale_ids' => ['sometimes', 'array', 'max:20'],
            'up_sale_ids.*' => ['integer', 'min:1'],
            'cross_sale_ids' => ['sometimes', 'array', 'max:20'],
            'cross_sale_ids.*' => ['integer', 'min:1'],
        ]);

        if ($validated === []) {
            return $this->errorResponse(
                'nothing_to_update',
                'Provide related_ids, up_sale_ids or cross_sale_ids.',
                422
            );
        }

        $requested = collect(['related_ids', 'up_sale_ids', 'cross_sale_ids'])
            ->filter(fn (string $key): bool => array_key_exists($key, $validated))
            ->flatMap(fn (string $key): array => array_map('intval', $validated[$key]))
            ->unique()
            ->reject(fn (int $relatedId): bool => $relatedId === (int) $product->getKey())
            ->values();

        $allowed = Product::query()
            ->where('store_id', $store->getKey())
            ->where('is_variation', false)
            ->whereIn('id', $requested->all())
            ->pluck('id')
            ->map(fn ($value): int => (int) $value)
            ->all();

        $invalid = $requested->reject(fn (int $relatedId): bool => in_array($relatedId, $allowed, true))->values();

        if ($invalid->isNotEmpty()) {
            return $this->errorResponse(
                'invalid_relation_ids',
                'Every id must be another non-variation product of this store.',
                422,
                ['invalid_ids' => $invalid->all()]
            );
        }

        DB::transaction(function () use ($product, $validated, $allowed): void {
            if (array_key_exists('related_ids', $validated)) {
                $product->products()->sync($this->within($validated['related_ids'], $allowed));
            }

            if (array_key_exists('up_sale_ids', $validated)) {
                $product->upSales()->sync($this->within($validated['up_sale_ids'], $allowed));
            }

            if (array_key_exists('cross_sale_ids', $validated)) {
                $product->crossSales()->sync($this->within($validated['cross_sale_ids'], $allowed));
            }
        });

        $product = $product->refresh();

        return $this->dataResponse([
            'id' => $product->getKey(),
            'related_ids' => $this->idsOf($product->products()),
            'up_sale_ids' => $this->idsOf($product->upSales()),
            'cross_sale_ids' => $this->idsOf($product->crossSales()),
        ]);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @param  array<int, int>  $allowed
     * @return array<int, int>
     */
    protected function within(array $ids, array $allowed): array
    {
        return array_values(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => in_array($id, $allowed, true)
        ));
    }

    /**
     * @return array<int, int>
     */
    protected function idsOf(BelongsToMany $relation): array
    {
        return $relation
            ->reorder()
            ->pluck('ec_products.id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }
}
