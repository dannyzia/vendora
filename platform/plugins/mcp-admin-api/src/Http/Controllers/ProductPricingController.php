<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Exceptions\ApiRuleViolationException;
use Botble\McpAdminApi\Http\Requests\UpdateProductPricingRequest;
use Botble\McpAdminApi\Http\Resources\ProductPricingWriteResource;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ProductPricingController extends Controller
{
    public function update(
        UpdateProductPricingRequest $request,
        int $id,
        IdempotencyService $idempotency,
        AuditLogger $auditLogger
    ): ProductPricingWriteResource|JsonResponse {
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

        try {
            if ($dryRun) {
                $product = Product::query()->findOrFail($id);
                $this->assertSimpleProduct($product);

                [$before, $after] = $this->plan($product, $request);

                $this->record($request, $auditLogger, $id, $idempotencyKey, true, $before, $after);

                // Dry runs are never cached, so the same Idempotency-Key can be
                // reused for the following live (dry_run=false) confirmation.
                return (new ProductPricingWriteResource([
                    'dry_run' => true,
                    'before' => $before,
                    'after' => $after,
                ]))->response($request)->setStatusCode(200);
            }

            [$product, $before, $after] = DB::transaction(function () use ($id, $request): array {
                /** @var Product $product */
                $product = Product::query()->lockForUpdate()->findOrFail($id);

                $this->assertSimpleProduct($product);

                [$before, $after] = $this->plan($product, $request);

                $product->price = $after['price'];
                $product->sale_price = $after['sale_price'];
                $product->sale_type = $after['sale_type'];
                $product->start_date = $after['start_date'] ? Carbon::parse($after['start_date']) : null;
                $product->end_date = $after['end_date'] ? Carbon::parse($after['end_date']) : null;

                $product->save();

                return [$product, $before, $after];
            });
        } catch (ApiRuleViolationException $exception) {
            $state = isset($product) && $product instanceof Product ? $this->state($product) : null;

            $auditLogger->record($request, [
                'http_status' => $exception->status,
                'target_type' => 'product',
                'target_id' => $id,
                'dry_run' => $dryRun,
                'idempotency_key' => $idempotencyKey,
                'before_state' => $state,
            ]);

            return response()->json(array_merge([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
            ], $exception->meta), $exception->status);
        }

        event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

        $this->record($request, $auditLogger, $id, $idempotencyKey, false, $before, $after);

        $payload = (new ProductPricingWriteResource([
            'dry_run' => false,
            'product' => $product,
        ]))->resolve($request);

        $idempotency->put($request, $idempotencyKey, 200, $payload);

        return (new ProductPricingWriteResource([
            'dry_run' => false,
            'product' => $product,
        ]))->response($request)->setStatusCode(200);
    }

    protected function assertSimpleProduct(Product $product): void
    {
        if ($product->is_variation || $product->variations()->exists()) {
            throw new ApiRuleViolationException(
                'configurable_product_pricing_unsupported',
                'Pricing updates are only supported for simple products in v1.'
            );
        }
    }

    /**
     * @return array{0: array, 1: array}
     */
    protected function plan(Product $product, UpdateProductPricingRequest $request): array
    {
        $before = $this->state($product);
        $after = $before;

        if ($request->has('price')) {
            $after['price'] = (float) $request->input('price');
        }

        if ($request->has('sale_price')) {
            $after['sale_price'] = $request->input('sale_price') === null
                ? null
                : (float) $request->input('sale_price');
        }

        if ($request->has('sale_type')) {
            $after['sale_type'] = (int) $request->input('sale_type');
        }

        if ($request->has('start_date')) {
            $after['start_date'] = $request->input('start_date')
                ? Carbon::parse($request->input('start_date'))->toIso8601String()
                : null;
        }

        if ($request->has('end_date')) {
            $after['end_date'] = $request->input('end_date')
                ? Carbon::parse($request->input('end_date'))->toIso8601String()
                : null;
        }

        if ($after['sale_type'] === 0) {
            $after['start_date'] = null;
            $after['end_date'] = null;
        }

        $this->assertPricingRules(
            $product,
            $after,
            $request->boolean('confirm_large_change')
        );

        return [$before, $after];
    }

    protected function assertPricingRules(Product $product, array $after, bool $confirmed): void
    {
        if ($after['sale_price'] !== null && $after['sale_price'] > $after['price']) {
            throw new ApiRuleViolationException(
                'sale_price_exceeds_price',
                'sale_price must be less than or equal to price.'
            );
        }

        $currentEffective = $this->effectivePrice($product);

        if ($currentEffective <= 0) {
            return;
        }

        $thresholdPercent = (int) config('plugins.mcp-admin-api.general.price_change.max_drop_percent', 50);
        $floor = $currentEffective * (1 - ($thresholdPercent / 100));

        $violations = [];

        if ($after['price'] < $floor) {
            $violations['price'] = $after['price'];
        }

        if ($after['sale_price'] !== null && $after['sale_price'] < $floor) {
            $violations['sale_price'] = $after['sale_price'];
        }

        if ($violations && ! $confirmed) {
            throw new ApiRuleViolationException(
                'price_drop_confirmation_required',
                sprintf(
                    'The new price drops more than %d%% below the current effective price. Resend with confirm_large_change=true to proceed.',
                    $thresholdPercent
                ),
                422,
                [
                    'current_effective_price' => $currentEffective,
                    'minimum_allowed_price' => $floor,
                    'violating_fields' => array_keys($violations),
                ]
            );
        }
    }

    protected function effectivePrice(Product $product): float
    {
        $price = (float) $product->price;

        if ((int) $product->sale_type !== 1 || $product->sale_price === null) {
            return $price;
        }

        if ($product->start_date && $product->start_date->isFuture()) {
            return $price;
        }

        if ($product->end_date && $product->end_date->isPast()) {
            return $price;
        }

        $salePrice = (float) $product->sale_price;

        return $salePrice > 0 ? $salePrice : $price;
    }

    protected function state(Product $product): array
    {
        return [
            'price' => (float) $product->price,
            'sale_price' => $product->sale_price !== null ? (float) $product->sale_price : null,
            'sale_type' => (int) $product->sale_type,
            'start_date' => $product->start_date?->toIso8601String(),
            'end_date' => $product->end_date?->toIso8601String(),
        ];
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
