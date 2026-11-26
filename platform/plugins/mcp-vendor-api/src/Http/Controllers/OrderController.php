<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Models\Order;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Resources\OrderDetailResource;
use Botble\McpVendorApi\Http\Resources\OrderSummaryResource;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\VendorContext;
use Botble\Payment\Enums\PaymentStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Orders are queried directly on `store_id` (not Store::orders(), which only
 * returns finished orders) so pending orders stay visible to the vendor.
 */
class OrderController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function index(Request $request)
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(OrderStatusEnum::class))],
            'payment_status' => ['nullable', 'string', Rule::in(EnumValues::of(PaymentStatusEnum::class))],
            'search' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Order::query()
            ->where('store_id', $store->getKey())
            ->with(['payment'])
            ->withCount('products');

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['payment_status'])) {
            $query->whereHas('payment', function (Builder $builder) use ($validated): void {
                $builder->where('status', $validated['payment_status']);
            });
        }

        if (! empty($validated['search'])) {
            $query->where('code', 'like', '%'.$validated['search'].'%');
        }

        if (! empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $orders = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return OrderSummaryResource::collection($orders);
    }

    public function show(Request $request, int $id)
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        $order->load(['products', 'shippingAddress', 'shipment', 'payment']);

        return new OrderDetailResource($order);
    }
}
