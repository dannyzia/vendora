<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductVariation;
use Botble\Ecommerce\Services\Products\CreateProductVariationsService;
use Botble\Ecommerce\Services\Products\StoreAttributesOfProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The product toolbar on the product screen: versions, attributes and approval.
 *
 * Generating versions, adding an attribute row and attaching attribute sets all
 * run the services the panel buttons run, so a variation created here has the
 * same child product, SKU and quantity rows as one created in the panel. A
 * single variation is created, edited and deleted through
 * admin_manage_product_variations, so this controller only owns the bulk
 * operations the panel toolbar adds on top of that.
 */
class ProductVersionController extends OpsController
{
    protected const PERMISSION = 'products.edit';

    protected const PERMISSION_READ = 'products.index';

    public function generateAll(Request $request, int $productId, CreateProductVariationsService $service): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'attributes' => ['required', 'array', 'min:1'],
            'attributes.*' => ['integer', 'exists:ec_product_attributes,id'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->reject($request, 'product', $productId, 'product_not_found', sprintf('No product with id %d.', $productId), 404, [], $key);
        }

        $after = ['attributes' => $validated['attributes'], 'existing_variations' => $product->variations()->count()];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if (! $request->boolean('confirm_large_change', false)) {
            return $this->reject(
                $request,
                'product',
                $productId,
                'large_change_confirmation_required',
                'Generating every variation creates a child product per attribute combination. Resend with confirm_large_change=true after a human approved it.',
                422,
                ['required_field' => 'confirm_large_change'] + $after,
                $key
            );
        }

        try {
            $result = $service->execute($product, $validated['attributes']);
        } catch (Throwable $exception) {
            return $this->reject($request, 'product', $productId, 'variation_generation_failed', $exception->getMessage(), 422, $after, $key);
        }

        $created = count($result['created'] ?? []);

        $this->auditSuccess($request, 'product', $productId, $key, false, [], $after + ['created' => $created]);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $after + ['created' => $created],
            'data' => [
                'created' => $created,
                'variations' => $result['variations'] ?? [],
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function deleteMany(Request $request, int $productId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
        ]);

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'product',
                $productId,
                'delete_confirmation_required',
                'Deleting versions removes their child products. Resend with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['ids' => $validated['ids']],
                $key
            );
        }

        $variations = ProductVariation::query()
            ->where('configurable_product_id', $productId)
            ->whereIn('id', $validated['ids'])
            ->pluck('id')
            ->all();

        if ($variations === []) {
            return $this->reject($request, 'product', $productId, 'variation_not_found', 'None of those versions belong to this product.', 404, ['ids' => $validated['ids']], $key);
        }

        $before = ['ids' => $variations];

        if ($dryRun) {
            $this->auditSuccess($request, 'product', $productId, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        DB::transaction(function () use ($variations): void {
            foreach ($variations as $variationId) {
                ProductVariation::query()->find($variationId)?->delete();
            }
        });

        $this->auditSuccess($request, 'product', $productId, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => count($variations)]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function addAttribute(Request $request, int $productId, StoreAttributesOfProductService $service): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'added_attributes' => ['required', 'array', 'min:1'],
            'added_attributes.*' => ['integer', 'exists:ec_product_attributes,id'],
            'added_attribute_sets' => ['required', 'array', 'min:1'],
            'added_attribute_sets.*' => ['integer', 'exists:ec_product_attribute_sets,id'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->reject($request, 'product', $productId, 'product_not_found', sprintf('No product with id %d.', $productId), 404, [], $key);
        }

        $after = [
            'added_attributes' => $validated['added_attributes'],
            'added_attribute_sets' => $validated['added_attribute_sets'],
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if (! $request->boolean('confirm_large_change', false)) {
            return $this->reject(
                $request,
                'product',
                $productId,
                'large_change_confirmation_required',
                'Adding an attribute creates a variation row and its child product. Resend with confirm_large_change=true after a human approved it.',
                422,
                ['required_field' => 'confirm_large_change'] + $after,
                $key
            );
        }

        try {
            $variationId = DB::transaction(function () use ($product, $validated, $service): int {
                $result = ProductVariation::getVariationByAttributesOrCreate((int) $product->getKey(), $validated['added_attributes']);

                $service->execute($product, $validated['added_attribute_sets'], $validated['added_attributes']);

                return (int) $result['variation']->getKey();
            });
        } catch (Throwable $exception) {
            return $this->reject($request, 'product', $productId, 'variation_attribute_failed', $exception->getMessage(), 422, $after, $key);
        }

        $this->auditSuccess($request, 'product', $productId, $key, false, [], $after + ['variation_id' => $variationId]);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $after,
            'data' => ['variation_id' => $variationId],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function setRelatedAttributes(Request $request, int $productId, StoreAttributesOfProductService $service): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'attribute_sets' => ['nullable', 'array'],
            'attribute_sets.*' => ['integer', 'exists:ec_product_attribute_sets,id'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->reject($request, 'product', $productId, 'product_not_found', sprintf('No product with id %d.', $productId), 404, [], $key);
        }

        $before = ['attribute_sets' => $product->productAttributeSets()->allRelatedIds()->all()];
        $after = ['attribute_sets' => $validated['attribute_sets'] ?? []];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $service->execute($product, $after['attribute_sets']);

        $this->auditSuccess($request, 'product', $productId, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => ['attribute_sets' => $product->fresh()->productAttributeSets()->allRelatedIds()->all()],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function approve(Request $request, int $productId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->reject($request, 'product', $productId, 'product_not_found', sprintf('No product with id %d.', $productId), 404, [], $key);
        }

        $before = ['status' => $product->status?->getValue()];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, $before, ['status' => BaseStatusEnum::PUBLISHED]);

            return $this->writeResponse(true, $before, ['status' => BaseStatusEnum::PUBLISHED]);
        }

        $product->status = BaseStatusEnum::PUBLISHED;

        if ($this->hasApprovalColumn()) {
            $product->approved_by = (int) (auth()->id() ?? 0);
        }

        $product->save();

        $variationIds = $product->variations()->pluck('product_id')->all();

        if ($variationIds !== []) {
            Product::query()->whereIn('id', $variationIds)->update(['status' => BaseStatusEnum::PUBLISHED]);
        }

        $this->auditSuccess($request, 'product', $productId, $key, false, $before, ['status' => BaseStatusEnum::PUBLISHED]);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => ['status' => BaseStatusEnum::PUBLISHED], 'data' => $product->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The order screen's quick "create product" modal, reduced to a product row.
     */
    public function createInline(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:published,draft,pending'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $after = array_intersect_key($validated, array_flip(['name', 'sku', 'price', 'status']));

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $product = Product::query()->create([
            'name' => $validated['name'],
            'sku' => $validated['sku'] ?? null,
            'price' => $validated['price'],
            'status' => $validated['status'] ?? BaseStatusEnum::DRAFT,
        ]);

        $this->auditSuccess($request, 'product', $product->getKey(), $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $product];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function hasApprovalColumn(): bool
    {
        return Product::query()->getConnection()->getSchemaBuilder()->hasColumn('ec_products', 'approved_by');
    }
}
