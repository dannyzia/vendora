<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UpdateProductPricingRequest;
use Botble\McpVendorApi\Http\Resources\ProductResource;
use Botble\McpVendorApi\Support\VendorContext;
use Carbon\Carbon;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductPricingController extends Controller
{
    use HandlesVendorWrite;

    public function update(UpdateProductPricingRequest $request, int $id)
    {
        $store = VendorContext::store($request);
        $product = $this->productFor($store, $id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        if ($product->is_variation || $product->variations()->exists()) {
            return $this->errorResponse(
                'configurable_product_pricing_unsupported',
                'Set the price on each variation of a configurable product instead.',
                422
            );
        }

        $validated = $request->validated();

        try {
            DB::transaction(function () use ($product, $validated): void {
                /** @var Product $product */
                $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

                if (array_key_exists('price', $validated)) {
                    $product->price = $validated['price'];
                }

                if (array_key_exists('sale_type', $validated)) {
                    $product->sale_type = (int) $validated['sale_type'];
                }

                if (array_key_exists('sale_price', $validated)) {
                    $product->sale_price = $validated['sale_price'];
                }

                if (array_key_exists('start_date', $validated)) {
                    $product->start_date = $validated['start_date'] ? Carbon::parse($validated['start_date']) : null;
                }

                if (array_key_exists('end_date', $validated)) {
                    $product->end_date = $validated['end_date'] ? Carbon::parse($validated['end_date']) : null;
                }

                if ((int) $product->sale_type === 0) {
                    $product->sale_price = null;
                    $product->start_date = null;
                    $product->end_date = null;
                }

                if ($product->sale_price !== null && (float) $product->sale_price > (float) $product->price) {
                    throw new \RuntimeException('sale_price_exceeds_price');
                }

                $product->save();
            });
        } catch (Throwable $exception) {
            if ($exception->getMessage() === 'sale_price_exceeds_price') {
                return $this->errorResponse('sale_price_exceeds_price', 'sale_price must be less than or equal to price.', 422);
            }

            return $this->errorResponse('pricing_write_failed', 'The price could not be saved: '.$exception->getMessage(), 500);
        }

        event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

        return $this->dataResponse((new ProductResource($product->refresh()))->resolve($request));
    }
}
