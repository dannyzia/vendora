<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductAttribute;
use Botble\Ecommerce\Models\ProductVariation;
use Botble\Ecommerce\Models\ProductVariationItem;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveProductVariationRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Product variations, stored the way Botble stores them: a row in
 * `ec_product_variations`, its attribute rows in `ec_product_variation_items`
 * and a child product row in `ec_products` with `is_variation = 1`.
 */
class ProductVariationController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'confirm_delete', 'idempotency_key'];

    /**
     * @var string[]
     */
    protected const VARIATION_PRODUCT_FIELDS = [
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

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function store(SaveProductVariationRequest $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'products.edit', 'product_variation', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product_variation', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $parent = Product::query()->find($id);

        if (! $parent || $parent->is_variation) {
            return $this->reject(
                $request,
                'product_variation',
                $id,
                'product_not_found',
                sprintf('No configurable product with id %d.', $id),
                404,
                [],
                $key
            );
        }

        $data = Arr::except($request->validated(), self::CONTROL_KEYS);
        $attributeIds = array_values(array_unique(array_map('intval', (array) ($data['attribute_ids'] ?? []))));

        $existing = ProductVariation::getVariationByAttributes($id, $attributeIds);

        if ($existing) {
            return $this->reject(
                $request,
                'product_variation',
                (int) $existing->getKey(),
                'variation_exists',
                'A variation with exactly these attributes already exists.',
                409,
                ['variation_id' => (int) $existing->getKey()],
                $key
            );
        }

        $plan = [
            'configurable_product_id' => $id,
            'attribute_ids' => $attributeIds,
            'fields' => Arr::only($data, self::VARIATION_PRODUCT_FIELDS),
            'images' => $data['images'] ?? [],
            'is_default' => (bool) ($data['is_default'] ?? false),
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'product_variation', $id, $key, true, [], $plan);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $plan,
                'data' => $plan,
            ]);
        }

        try {
            /** @var array{0: ProductVariation, 1: Product} $result */
            $result = DB::transaction(function () use ($id, $parent, $attributeIds, $data, $request): array {
                $created = ProductVariation::getVariationByAttributesOrCreate($id, $attributeIds);

                /** @var ProductVariation $variation */
                $variation = $created['variation'];

                $child = new Product;
                $child->fill(Arr::only($data, self::VARIATION_PRODUCT_FIELDS));
                $child->name = $parent->name;
                $child->status = $parent->status;
                $child->brand_id = $parent->brand_id;
                $child->product_type = $parent->product_type;
                $child->store_id = $parent->store_id;
                $child->is_variation = true;
                $child->price = $data['price'] ?? $parent->price;
                $child->sale_price = $data['sale_price'] ?? $parent->sale_price;
                $child->sale_type = (int) ($data['sale_type'] ?? $parent->sale_type);
                $child->images = (string) json_encode(array_values(array_filter((array) ($data['images'] ?? []))));
                $child->save();

                $isFirst = ! ProductVariation::query()
                    ->where('configurable_product_id', $id)
                    ->where('id', '!=', $variation->getKey())
                    ->exists();

                $variation->product_id = $child->getKey();
                $variation->is_default = (bool) ($data['is_default'] ?? false) || $isFirst;
                $variation->save();

                if ($variation->is_default) {
                    ProductVariation::query()
                        ->where('configurable_product_id', $id)
                        ->where('id', '!=', $variation->getKey())
                        ->update(['is_default' => false]);
                }

                $attributeSetIds = ProductAttribute::query()
                    ->whereIn('id', $attributeIds)
                    ->pluck('attribute_set_id')
                    ->map(static fn ($setId): int => (int) $setId)
                    ->unique()
                    ->values()
                    ->all();

                if ($attributeSetIds !== []) {
                    $parent->productAttributeSets()->syncWithoutDetaching($attributeSetIds);
                }

                event(new CreatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $child));

                return [$variation, $child];
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'product_variation',
                $id,
                'variation_write_failed',
                'The variation could not be created: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        [$variation, $child] = $result;
        $after = $this->snapshot($variation, $child);

        $this->auditSuccess($request, 'product_variation', (int) $variation->getKey(), $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(SaveProductVariationRequest $request, int $id, int $variationId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'products.edit', 'product_variation', $variationId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product_variation', $variationId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $variation = ProductVariation::query()
            ->where('configurable_product_id', $id)
            ->find($variationId);

        if (! $variation) {
            return $this->reject(
                $request,
                'product_variation',
                $variationId,
                'variation_not_found',
                sprintf('No variation %d for product %d.', $variationId, $id),
                404,
                [],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);
        $before = $this->snapshot($variation, $variation->product);
        $after = array_merge($before, Arr::only($data, self::VARIATION_PRODUCT_FIELDS), [
            'is_default' => (bool) ($data['is_default'] ?? $before['is_default']),
            'images' => $data['images'] ?? $before['images'],
        ]);

        if ($dryRun) {
            $this->auditSuccess($request, 'product_variation', $variationId, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($variation, $data, $id, $request): void {
                /** @var Product $child */
                $child = $variation->product;

                $child->fill(Arr::only($data, self::VARIATION_PRODUCT_FIELDS));

                if (array_key_exists('images', $data)) {
                    $child->images = (string) json_encode(array_values(array_filter((array) $data['images'])));
                }

                if ($child->sale_price !== null && (float) $child->sale_price > (float) $child->price) {
                    $child->sale_price = null;
                }

                $child->save();

                if (array_key_exists('is_default', $data) && $data['is_default']) {
                    ProductVariation::query()
                        ->where('configurable_product_id', $id)
                        ->where('id', '!=', $variation->getKey())
                        ->update(['is_default' => false]);

                    $variation->is_default = true;
                } elseif (array_key_exists('is_default', $data)) {
                    $variation->is_default = false;
                }

                $variation->save();

                if (! empty($data['attribute_ids'])) {
                    $attributeIds = array_values(array_unique(array_map('intval', (array) $data['attribute_ids'])));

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
            return $this->reject(
                $request,
                'product_variation',
                $variationId,
                'variation_write_failed',
                'The variation could not be updated: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $variation->refresh();
        $afterState = $this->snapshot($variation, $variation->product);

        $this->auditSuccess($request, 'product_variation', $variationId, $key, false, $before, $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id, int $variationId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'products.destroy', 'product_variation', $variationId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product_variation', $variationId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $variation = ProductVariation::query()
            ->where('configurable_product_id', $id)
            ->find($variationId);

        if (! $variation) {
            return $this->reject(
                $request,
                'product_variation',
                $variationId,
                'variation_not_found',
                sprintf('No variation %d for product %d.', $variationId, $id),
                404,
                [],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);
        $before = $this->snapshot($variation, $variation->product);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'product_variation',
                $variationId,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['variation_id' => $variationId],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'product_variation', $variationId, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        $wasDefault = (bool) $variation->is_default;

        try {
            DB::transaction(function () use ($variation, $wasDefault): void {
                $variation->delete();

                if (! $wasDefault) {
                    return;
                }

                $next = ProductVariation::query()
                    ->where('configurable_product_id', $variation->configurable_product_id)
                    ->first();

                if ($next) {
                    $next->is_default = true;
                    $next->save();
                }
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'product_variation',
                $variationId,
                'variation_write_failed',
                'The variation could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'product_variation', $variationId, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $variationId, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(ProductVariation $variation, ?Product $child): array
    {
        return [
            'id' => (int) $variation->getKey(),
            'configurable_product_id' => (int) $variation->configurable_product_id,
            'product_id' => $variation->product_id !== null ? (int) $variation->product_id : null,
            'is_default' => (bool) $variation->is_default,
            'attribute_ids' => $variation->variationItems()->pluck('attribute_id')
                ->map(static fn ($id): int => (int) $id)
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
