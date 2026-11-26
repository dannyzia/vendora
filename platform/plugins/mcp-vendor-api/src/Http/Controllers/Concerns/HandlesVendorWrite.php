<?php

namespace Botble\McpVendorApi\Http\Controllers\Concerns;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Product;
use Botble\Marketplace\Models\Store;
use Illuminate\Http\JsonResponse;

/**
 * Response helpers and the only two record lookups a vendor controller may use.
 * Both lookups filter by the authenticated store id, so a foreign id is a 404 and
 * never reveals that the row exists.
 */
trait HandlesVendorWrite
{
    /**
     * @param  array<string, mixed>  $meta
     */
    protected function errorResponse(string $code, string $message, int $status, array $meta = []): JsonResponse
    {
        return response()->json(array_merge([
            'message' => $message,
            'code' => $code,
        ], $meta), $status);
    }

    protected function dataResponse(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    protected function productFor(Store $store, int $id): ?Product
    {
        return Product::query()
            ->where('store_id', $store->getKey())
            ->find($id);
    }

    protected function orderFor(Store $store, int $id): ?Order
    {
        return Order::query()
            ->where('store_id', $store->getKey())
            ->find($id);
    }
}
