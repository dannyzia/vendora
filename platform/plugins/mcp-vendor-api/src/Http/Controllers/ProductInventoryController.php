<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UpdateProductInventoryRequest;
use Botble\McpVendorApi\Http\Resources\ProductResource;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductInventoryController extends Controller
{
    use HandlesVendorWrite;

    public function update(UpdateProductInventoryRequest $request, int $id)
    {
        $store = VendorContext::store($request);
        $product = $this->productFor($store, $id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        $validated = $request->validated();

        try {
            DB::transaction(function () use ($product, $validated): void {
                /** @var Product $product */
                $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

                foreach (['quantity', 'stock_status', 'with_storehouse_management'] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $product->{$field} = $validated[$field];
                    }
                }

                $product->save();
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('inventory_write_failed', 'The inventory could not be saved: '.$exception->getMessage(), 500);
        }

        event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

        return $this->dataResponse((new ProductResource($product->refresh()))->resolve($request));
    }
}
