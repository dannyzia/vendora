<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductVariation;
use Botble\Ecommerce\Models\ProductVariationItem;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\SaveProductVariationRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Variations are stored the Botble way: a row in `ec_product_variations` linked
 * to a child product in `ec_products` with `is_variation = 1`. The parent product
 * must belong to the authenticated store and the child is created in that store.
 */
class ProductVariationController extends Controller
{
    use HandlesVendorWrite;

    /**
     * @var string[]
     */
    protected const CHILD_FIELDS = [
        'sku',
        'price',
        'sale_price',
        'sale_type',
        'quantity',
        'stock_status',
        'with_storehouse_management',
        'allow_checkout_when_out_of_stock',
        'image',
        'description',
    ];

    public function store(SaveProductVariationRequest $request, int $id)
    {
        $store = VendorContext::store($request);
        $parent = $this->productFor($store, $id);

        if (! $parent || $parent->is_variation) {
            return $this->errorResponse('product_not_found', sprintf('No configurable product with id %d in your store.', $id), 404);
        }

        $validated = $request->validated();
        $attributeIds = array_values(array_unique(array_map('intval', (array) $validated['attribute_ids'])));

        $existing = ProductVariation::getVariationByAttributes($id, $attributeIds);

        if ($existing) {
            return $this->errorResponse(
                'variation_exists',
                'A variation with exactly these attributes already exists.',
                409,
                ['variation_id' => (int) $existing->getKey()]
            );
        }

        try {
            $variation = DB::transaction(function () use ($parent, $attributeIds, $validated, $request): ProductVariation {
                $created = ProductVariation::getVariationByAttributesOrCreate($parent->getKey(), $attributeIds);

                /** @var ProductVariation $variation */
                $variation = $created['variation'];

                $child = new Product;
                $child->fill(Arr::only($validated, self::CHILD_FIELDS));
                $child->name = $parent->name;
                $child->status = $parent->status;
                $child->brand_id = $parent->brand_id;
                $child->product_type = $parent->product_type;
                $child->store_id = $parent->store_id;
                $child->is_variation = true;
                $child->price = $validated['price'] ?? $parent->price;
                $child->sale_price = $validated['sale_price'] ?? null;
                $child->sale_type = (int) ($validated['sale_type'] ?? 0);
                $child->save();

                $isFirst = ! ProductVariation::query()
                    ->where('configurable_product_id', $parent->getKey())
                    ->where('id', '!=', $variation->getKey())
                    ->exists();

                $variation->product_id = $child->getKey();
                $variation->is_default = (bool) ($validated['is_default'] ?? false) || $isFirst;
                $variation->save();

                if ($variation->is_default) {
                    ProductVariation::query()
                        ->where('configurable_product_id', $parent->getKey())
                        ->where('id', '!=', $variation->getKey())
                        ->update(['is_default' => false]);
                }

                event(new CreatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $child));

                return $variation;
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('variation_write_failed', 'The variation could not be created: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse($this->snapshot($variation->refresh()), 201);
    }

    public function update(SaveProductVariationRequest $request, int $id, int $variationId)
    {
        $store = VendorContext::store($request);
        $parent = $this->productFor($store, $id);

        if (! $parent || $parent->is_variation) {
            return $this->errorResponse('product_not_found', sprintf('No configurable product with id %d in your store.', $id), 404);
        }

        $variation = ProductVariation::query()
            ->where('configurable_product_id', $parent->getKey())
            ->find($variationId);

        if (! $variation) {
            return $this->errorResponse(
                'variation_not_found',
                sprintf('No variation %d for product %d.', $variationId, $id),
                404
            );
        }

        $validated = $request->validated();

        try {
            DB::transaction(function () use ($variation, $parent, $validated, $request): void {
                /** @var Product $child */
                $child = $variation->product;

                $child->fill(Arr::only($validated, self::CHILD_FIELDS));

                if (array_key_exists('sale_price', $validated)) {
                    $child->sale_price = $validated['sale_price'];
                }

                if ((int) $child->sale_type === 0) {
                    $child->sale_price = null;
                }

                if ($child->sale_price !== null && (float) $child->sale_price > (float) $child->price) {
                    throw new \RuntimeException('sale_price_exceeds_price');
                }

                $child->save();

                if (array_key_exists('is_default', $validated)) {
                    if ($validated['is_default']) {
                        ProductVariation::query()
                            ->where('configurable_product_id', $parent->getKey())
                            ->where('id', '!=', $variation->getKey())
                            ->update(['is_default' => false]);

                        $variation->is_default = true;
                    } else {
                        $variation->is_default = false;
                    }
                }

                $variation->save();

                if (! empty($validated['attribute_ids'])) {
                    $attributeIds = array_values(array_unique(array_map('intval', (array) $validated['attribute_ids'])));

                    $variation->variationItems()->delete();

                    foreach ($attributeIds as $attributeId) {
                        ProductVariationItem::query()->firstOrCreate([
                            'variation_id' => $variation->getKey(),
                            'attribute_id' => $attributeId,
                        ]);
                    }
                }

                event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $child));
            });
        } catch (Throwable $exception) {
            if ($exception->getMessage() === 'sale_price_exceeds_price') {
                return $this->errorResponse('sale_price_exceeds_price', 'sale_price must be less than or equal to price.', 422);
            }

            return $this->errorResponse('variation_write_failed', 'The variation could not be updated: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse($this->snapshot($variation->refresh()));
    }

    public function destroy(Request $request, int $id, int $variationId)
    {
        $store = VendorContext::store($request);
        $parent = $this->productFor($store, $id);

        if (! $parent || $parent->is_variation) {
            return $this->errorResponse('product_not_found', sprintf('No configurable product with id %d in your store.', $id), 404);
        }

        $variation = ProductVariation::query()
            ->where('configurable_product_id', $parent->getKey())
            ->find($variationId);

        if (! $variation) {
            return $this->errorResponse(
                'variation_not_found',
                sprintf('No variation %d for product %d.', $variationId, $id),
                404
            );
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting a variation is permanent. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['variation_id' => $variationId]
            );
        }

        $wasDefault = (bool) $variation->is_default;

        try {
            DB::transaction(function () use ($variation, $parent, $wasDefault): void {
                $variation->delete();

                if (! $wasDefault) {
                    return;
                }

                $next = ProductVariation::query()
                    ->where('configurable_product_id', $parent->getKey())
                    ->first();

                if ($next) {
                    $next->is_default = true;
                    $next->save();
                }
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('variation_write_failed', 'The variation could not be deleted: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse(['id' => $variationId, 'deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(ProductVariation $variation): array
    {
        $child = $variation->product;

        return [
            'id' => (int) $variation->getKey(),
            'variation_id' => (int) $variation->getKey(),
            'configurable_product_id' => (int) $variation->configurable_product_id,
            'product_id' => $variation->product_id !== null ? (int) $variation->product_id : null,
            'is_default' => (bool) $variation->is_default,
            'attribute_ids' => $variation->variationItems()->pluck('attribute_id')
                ->map(static fn ($attributeId): int => (int) $attributeId)
                ->all(),
            'sku' => $child?->sku,
            'price' => $child ? (float) $child->price : null,
            'sale_price' => $child && $child->sale_price !== null ? (float) $child->sale_price : null,
            'quantity' => $child ? (int) $child->quantity : null,
            'stock_status' => $child?->stock_status?->getValue(),
            'with_storehouse_management' => $child ? (bool) $child->with_storehouse_management : null,
            'image' => $child?->image,
        ];
    }
}
