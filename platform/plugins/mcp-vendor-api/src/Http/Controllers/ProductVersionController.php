<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Ecommerce\Http\Controllers\ProductController;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductVariation;
use Botble\Ecommerce\Services\Products\CreateProductVariationsService;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\GenerateProductVersionsRequest;
use Botble\McpVendorApi\Http\Requests\UpdateProductVersionsRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The two bulk actions of the dashboard's product version screen: creating every
 * attribute combination at once, and saving the whole version grid in one write.
 *
 * Both hand off to the platform's own services, so prices, SKUs and stock are
 * derived exactly as they are in the panel; a single version is still created,
 * updated or deleted through vendor_manage_variations.
 */
class ProductVersionController extends Controller
{
    use HandlesVendorWrite;

    /**
     * Attribute values owned by the store, expressed as every combination the
     * product does not have yet.
     */
    public function generate(GenerateProductVersionsRequest $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $product = $this->versionedProduct($store->getKey(), $id);

        if (! $product instanceof Product) {
            return $this->errorResponse('product_not_found', 'No product of this store has that id.', 404);
        }

        if ($product->variations()->exists()) {
            return $this->errorResponse(
                'versions_exist',
                'This product already has versions. Delete the ones to replace or use vendor_manage_variations to edit them.',
                422
            );
        }

        try {
            $variations = app(CreateProductVariationsService::class)
                ->execute($product, $request->attributeIds());
        } catch (Throwable $exception) {
            Log::error('Vendor MCP product version generation failed', [
                'product_id' => $product->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('version_generation_failed', 'The versions could not be generated.', 500);
        }

        return $this->dataResponse([
            'product_id' => (int) $product->getKey(),
            'created' => $variations->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
            'count' => $variations->count(),
        ]);
    }

    /**
     * Save several versions of one product in one call, keyed by version id.
     */
    public function updateAll(UpdateProductVersionsRequest $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $product = $this->versionedProduct($store->getKey(), $id);

        if (! $product instanceof Product) {
            return $this->errorResponse('product_not_found', 'No product of this store has that id.', 404);
        }

        $versions = $request->versions();

        $unknown = $this->foreignVersionIds($store->getKey(), $product->getKey(), array_keys($versions));

        if ($unknown !== []) {
            return $this->errorResponse(
                'version_not_found',
                'These version ids do not belong to this product.',
                422,
                ['unknown_ids' => $unknown]
            );
        }

        try {
            app(ProductController::class)
                ->postSaveAllVersions($versions, $product->getKey(), new BaseHttpResponse, true);
        } catch (Throwable $exception) {
            Log::error('Vendor MCP bulk version save failed', [
                'product_id' => $product->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('version_write_failed', 'The versions could not be saved.', 500);
        }

        return $this->dataResponse($this->snapshot($product));
    }

    protected function versionedProduct(int $storeId, int $productId): ?Product
    {
        return Product::query()
            ->where('store_id', $storeId)
            ->where('is_variation', 0)
            ->find($productId);
    }

    /**
     * Ids that are not a variation of this product. Checked before any write, so a
     * mixed payload writes nothing rather than half of it.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    protected function foreignVersionIds(int $storeId, int $productId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $owned = ProductVariation::query()
            ->whereIn('id', $ids)
            ->where('configurable_product_id', $productId)
            ->whereHas('product', function ($query) use ($storeId): void {
                $query->where('store_id', $storeId);
            })
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values(array_diff($ids, $owned));
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Product $product): array
    {
        $variations = ProductVariation::query()
            ->where('configurable_product_id', $product->getKey())
            ->orderBy('id')
            ->get();

        return [
            'product_id' => (int) $product->getKey(),
            'count' => $variations->count(),
            'versions' => $variations->map(static function (ProductVariation $variation): array {
                return [
                    'id' => (int) $variation->getKey(),
                    'sku' => $variation->sku,
                    'price' => (float) $variation->price,
                    'sale_price' => $variation->sale_price === null ? null : (float) $variation->sale_price,
                    'quantity' => $variation->quantity === null ? null : (int) $variation->quantity,
                    'stock_status' => $variation->stock_status,
                    'is_default' => (bool) $variation->is_default,
                ];
            })->values()->all(),
        ];
    }
}
