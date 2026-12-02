<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\DeletedContentEvent;
use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Ecommerce\Models\Order;
use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Resources\OrderDetailResource;
use Botble\McpVendorApi\Http\Resources\OrderSummaryResource;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\VendorContext;
use Botble\Payment\Enums\PaymentStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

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

    /**
     * Mirror of Botble\Marketplace\Http\Controllers\Fronts\OrderController@destroy:
     * the vendor dashboard's delete button, gated by the same two settings.
     *
     * The deletion itself is the Order model's own: its `deleted` hook restocks the
     * products and removes the shipment, histories, items, address, invoice, payment
     * and metadata, so no money or stock rule is reimplemented here. The hook only
     * runs inside a transaction, as DeleteResourceAction does in the panel.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);

        if (! EcommerceHelper::isOrderDeletionEnabled()) {
            return $this->errorResponse(
                'order_deletion_disabled',
                'Order deletion is turned off in the ecommerce settings, so no order can be deleted. An administrator has to enable it first.',
                403,
                ['setting' => EcommerceHelper::getSettingPrefix().'order_deletion_enabled']
            );
        }

        if (! MarketplaceHelper::allowVendorDeleteTheirOrders()) {
            return $this->errorResponse(
                'order_deletion_disabled',
                'Vendors are not allowed to delete their own orders on this marketplace. An administrator has to enable it first.',
                403,
                ['setting' => MarketplaceHelper::getSettingKey('allow_vendor_delete_their_orders')]
            );
        }

        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting an order restocks its products and removes its items, histories, shipment, invoice and payment. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['order_id' => (int) $order->getKey(), 'order_code' => $order->code]
            );
        }

        // The panel reaches destroy() through findOrFail(), which only matches finished
        // orders. Refuse the same orders here, but say why instead of answering 404.
        if (! $order->is_finished) {
            return $this->errorResponse(
                'order_not_finished',
                'Only a finished order can be deleted. Complete or cancel this order first.',
                422,
                [
                    'order_id' => (int) $order->getKey(),
                    'order_code' => $order->code,
                    'status' => $order->status?->getValue(),
                    'is_finished' => false,
                ]
            );
        }

        $orderCode = $order->code;

        try {
            DB::transaction(function () use ($order, $request): void {
                $order->delete();

                DeletedContentEvent::dispatch(Order::class, $request, $order);
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('order_delete_failed', 'The order could not be deleted: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse([
            'id' => $id,
            'code' => $orderCode,
            'deleted' => true,
        ]);
    }
}
