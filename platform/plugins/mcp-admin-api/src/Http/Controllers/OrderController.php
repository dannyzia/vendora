<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Models\Order;
use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Resources\OrderDetailResource;
use Botble\McpAdminApi\Http\Resources\OrderSummaryResource;
use Botble\McpAdminApi\Support\EnumValues;
use Botble\Payment\Enums\PaymentStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(OrderStatusEnum::class))],
            'payment_status' => ['nullable', 'string', Rule::in(EnumValues::of(PaymentStatusEnum::class))],
            'store_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Order::query()
            ->with(['payment', 'user'])
            ->withCount('products');

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['payment_status'])) {
            $query->whereHas('payment', function (Builder $builder) use ($validated): void {
                $builder->where('status', $validated['payment_status']);
            });
        }

        if (! empty($validated['store_id'])) {
            $query->where('store_id', $validated['store_id']);
        }

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('code', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function (Builder $customer) use ($search): void {
                        $customer
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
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

    public function show(int $id): OrderDetailResource
    {
        $order = Order::query()
            ->with(['products', 'shippingAddress', 'shipment', 'payment', 'user'])
            ->findOrFail($id);

        $store = null;

        if (is_plugin_active('marketplace') && $order->store_id) {
            $store = Store::query()
                ->select(['id', 'name', 'email', 'phone', 'status'])
                ->find($order->store_id);
        }

        $order->setRelation('store', $store);

        return new OrderDetailResource($order);
    }
}
