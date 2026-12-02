<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Services\Products\DuplicateProductService;
use Botble\McpAdminApi\Exceptions\ApiRuleViolationException;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveProductRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Services\ProductWriteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Full product create, update and delete.
 *
 * Every call is audited (including dry runs and rejections), every live write is
 * idempotent and transactional, and the >50% price-drop guardrail is enforced on
 * the API surface that can change a selling price.
 */
class ProductWriteController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'confirm_large_change', 'confirm_delete', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected ProductWriteService $products,
    ) {}

    public function store(SaveProductRequest $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(SaveProductRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    /**
     * Mirror of the panel's products.duplicate button, which calls
     * Botble\Ecommerce\Http\Controllers\ProductController@duplicate and therefore
     * DuplicateProductService: the copy keeps the source name and status, gets a
     * random five-character sku suffix, a fresh slug row and copies every relation
     * the service reproduces. Nothing about the copy rules lives here; only the
     * permission, idempotency, dry run and audit wrapper is this plugin's.
     */
    public function duplicate(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'products.duplicate', 'product', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $product = Product::query()->find($id);

        if (! $product) {
            return $this->reject($request, 'product', $id, 'product_not_found', sprintf('No product with id %d.', $id), 404, [], $key);
        }

        $before = $this->products->snapshot($product);

        if ($dryRun) {
            $this->auditSuccess($request, 'product', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'source_id' => $id,
                'before' => $before,
                'after' => null,
                'data' => null,
                'plan' => [
                    'copied' => [
                        'product columns and images',
                        'categories, collections, labels and tags',
                        'attribute sets, taxes and the faq schema config',
                        'related, up-sell, cross-sell and grouped products',
                        'options with their values',
                        'variations with their attribute links',
                    ],
                    'name' => 'kept as the source name: the panel does not rename the copy',
                    'sku' => 'the source sku plus a random five-character suffix',
                    'slug' => 'a new slug row for the copy, built from the name and the new id',
                ],
            ]);
        }

        try {
            $copy = DB::transaction(fn (): Product => app(DuplicateProductService::class)->handle($product));
        } catch (Throwable $exception) {
            $this->auditLogger->record($request, [
                'http_status' => 500,
                'target_type' => 'product',
                'target_id' => $id,
                'dry_run' => false,
                'idempotency_key' => $key,
            ]);

            return $this->errorResponse(
                'product_duplicate_failed',
                'The product could not be duplicated: '.$exception->getMessage(),
                500
            );
        }

        $after = $this->products->snapshot($copy);
        $copyId = (int) $copy->getKey();

        $this->auditSuccess($request, 'product', $copyId, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'source_id' => $id,
            'before' => $before,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'products.destroy', 'product', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'product',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $product = Product::query()->find($id);

        if (! $product) {
            return $this->reject($request, 'product', $id, 'product_not_found', sprintf('No product with id %d.', $id), 404, [], $key);
        }

        $before = $this->products->snapshot($product);

        if ($dryRun) {
            $this->auditSuccess($request, 'product', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        $this->products->delete($product, $request);

        $this->auditSuccess($request, 'product', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function write(SaveProductRequest $request, ?int $id): JsonResponse
    {
        $isCreate = $id === null;
        $permission = $isCreate ? 'products.create' : 'products.edit';

        if ($denied = $this->denyMissingPermission($request, $permission, 'product', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        try {
            if ($isCreate) {
                return $this->createProduct($request, $data, $key, $dryRun);
            }

            return $this->updateProduct($request, (int) $id, $data, $key, $dryRun);
        } catch (ApiRuleViolationException $exception) {
            $this->auditLogger->record($request, [
                'http_status' => $exception->status,
                'target_type' => 'product',
                'target_id' => $id,
                'dry_run' => $dryRun,
                'idempotency_key' => $key,
            ]);

            return $this->errorResponse(
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $exception->meta
            );
        } catch (Throwable $exception) {
            $this->auditLogger->record($request, [
                'http_status' => 500,
                'target_type' => 'product',
                'target_id' => $id,
                'dry_run' => $dryRun,
                'idempotency_key' => $key,
            ]);

            return $this->errorResponse(
                'product_write_failed',
                'The product could not be saved: '.$exception->getMessage(),
                500
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function createProduct(Request $request, array $data, string $key, bool $dryRun): JsonResponse
    {
        if ($dryRun) {
            $this->auditSuccess($request, 'product', null, $key, true, [], $data);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $data,
                'data' => $data,
            ]);
        }

        $product = DB::transaction(fn (): Product => $this->products->create($data, $request));

        $after = $this->products->snapshot($product);

        $this->auditSuccess($request, 'product', (int) $product->getKey(), $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function updateProduct(Request $request, int $id, array $data, string $key, bool $dryRun): JsonResponse
    {
        if ($dryRun) {
            $product = Product::query()->find($id);

            if (! $product) {
                return $this->reject($request, 'product', $id, 'product_not_found', sprintf('No product with id %d.', $id), 404, [], $key);
            }

            $this->products->assertPriceDrop($product, $data, $request->boolean('confirm_large_change'));

            $before = $this->products->snapshot($product);
            $after = $this->products->planAfter($product, $data);

            $this->auditSuccess($request, 'product', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        /** @var array{0: Product, 1: array<string, mixed>, 2: string[]} $result */
        $result = DB::transaction(function () use ($id, $data, $request): array {
            /** @var Product $product */
            $product = Product::query()->lockForUpdate()->find($id);

            if (! $product) {
                throw new \RuntimeException('product_not_found');
            }

            $this->products->assertPriceDrop($product, $data, $request->boolean('confirm_large_change'));

            $before = $this->products->snapshot($product);

            [$saved, $ignored] = $this->products->update($product, $data, $request);

            return [$saved, $before, $ignored];
        });

        [$product, $before, $ignored] = $result;
        $after = $this->products->snapshot($product);

        $this->auditSuccess($request, 'product', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after,
            'ignored_fields' => $ignored,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
