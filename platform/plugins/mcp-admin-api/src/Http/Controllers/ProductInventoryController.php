<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Http\Requests\UpdateProductInventoryRequest;
use Botble\McpAdminApi\Http\Resources\ProductInventoryWriteResource;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ProductInventoryController extends Controller
{
    use SerializesValues;

    public function update(
        UpdateProductInventoryRequest $request,
        int $id,
        IdempotencyService $idempotency,
        AuditLogger $auditLogger
    ): ProductInventoryWriteResource|JsonResponse {
        $idempotencyKey = $idempotency->key($request);

        if (! $idempotencyKey) {
            $auditLogger->record($request, [
                'http_status' => 422,
                'target_type' => 'product',
                'target_id' => $id,
            ]);

            return response()->json([
                'message' => 'The Idempotency-Key header is required for write requests.',
                'code' => 'idempotency_key_required',
            ], 422);
        }

        $cached = $idempotency->get($request, $idempotencyKey);

        if ($cached) {
            return response()
                ->json($cached['body'], $cached['status'])
                ->header('Idempotency-Replayed', 'true');
        }

        $dryRun = $request->boolean('dry_run', true);
        $changes = $this->whitelistedChanges($request);

        if ($dryRun) {
            $product = Product::query()->findOrFail($id);
            $before = $this->state($product);
            $after = array_merge($before, $changes);

            $this->record($request, $auditLogger, $id, $idempotencyKey, true, $before, $after);

            // Dry runs are never cached: the client must be able to reuse the same
            // Idempotency-Key for the following live (dry_run=false) confirmation.
            return (new ProductInventoryWriteResource([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
            ]))->response($request)->setStatusCode(200);
        }

        [$product, $before, $after] = DB::transaction(function () use ($id, $changes): array {
            /** @var Product $product */
            $product = Product::query()->lockForUpdate()->findOrFail($id);

            $before = $this->state($product);
            $after = array_merge($before, $changes);

            // Assign only the whitelisted attributes. Saving lets Product's updated
            // observer run the default-variation parent sync and quantity/stock event.
            foreach ($changes as $attribute => $value) {
                $product->{$attribute} = $value;
            }

            $product->save();

            return [$product, $before, $after];
        });

        event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

        $this->record($request, $auditLogger, $id, $idempotencyKey, false, $before, $after);

        $payload = $this->resolvePayload($request, false, $before, $after, $product);
        $idempotency->put($request, $idempotencyKey, 200, $payload);

        return (new ProductInventoryWriteResource([
            'dry_run' => false,
            'product' => $product,
        ]))->response($request)->setStatusCode(200);
    }

    protected function whitelistedChanges(UpdateProductInventoryRequest $request): array
    {
        $changes = [];

        if ($request->has('quantity')) {
            $changes['quantity'] = (int) $request->input('quantity');
        }

        if ($request->has('stock_status')) {
            $changes['stock_status'] = (string) $request->input('stock_status');
        }

        if ($request->has('with_storehouse_management')) {
            $changes['with_storehouse_management'] = $request->boolean('with_storehouse_management');
        }

        return $changes;
    }

    protected function state(Product $product): array
    {
        return [
            'quantity' => (int) $product->quantity,
            'stock_status' => $this->enumValue($product->stock_status),
            'with_storehouse_management' => (bool) $product->with_storehouse_management,
        ];
    }

    protected function resolvePayload(
        Request $request,
        bool $dryRun,
        array $before,
        array $after,
        Product $product
    ): array {
        if ($dryRun) {
            return (new ProductInventoryWriteResource([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
            ]))->resolve($request);
        }

        return (new ProductInventoryWriteResource([
            'dry_run' => false,
            'product' => $product,
        ]))->resolve($request);
    }

    protected function record(
        Request $request,
        AuditLogger $auditLogger,
        int $id,
        string $idempotencyKey,
        bool $dryRun,
        array $before,
        array $after
    ): void {
        $auditLogger->record($request, [
            'http_status' => 200,
            'target_type' => 'product',
            'target_id' => $id,
            'dry_run' => $dryRun,
            'idempotency_key' => $idempotencyKey,
            'before_state' => $before,
            'after_state' => $after,
        ]);
    }
}
