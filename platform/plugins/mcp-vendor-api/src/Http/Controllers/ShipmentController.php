<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Enums\ShippingStatusEnum;
use Botble\Ecommerce\Models\Shipment;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * The vendor dashboard's shipments screen: the list, one shipment with its
 * history, and the delete button. The panel's ShipmentTable and
 * ShipmentController scope every row through the order's store; so does this.
 */
class ShipmentController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function index(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(ShippingStatusEnum::class))],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Shipment::query()
            ->whereHas('order', fn (Builder $builder) => $builder->where('store_id', $store->getKey()));

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['order_id'])) {
            $query->where('order_id', (int) $validated['order_id']);
        }

        if (! empty($validated['search'])) {
            $search = (string) $validated['search'];

            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('tracking_id', 'like', '%'.$search.'%')
                    ->orWhere('shipping_company_name', 'like', '%'.$search.'%')
                    ->orWhereHas('order', fn (Builder $order) => $order->where('code', 'like', '%'.$search.'%'));
            });
        }

        $shipments = $query
            ->with('order:id,code')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return $this->dataResponse([
            'data' => $shipments->getCollection()->map(fn (Shipment $shipment): array => $this->summary($shipment))->all(),
            'meta' => [
                'current_page' => $shipments->currentPage(),
                'last_page' => $shipments->lastPage(),
                'per_page' => $shipments->perPage(),
                'total' => $shipments->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $shipment = $this->shipmentFor($request, $id);

        if (! $shipment) {
            return $this->errorResponse('shipment_not_found', sprintf('No shipment with id %d for your store.', $id), 404);
        }

        $shipment->load(['order:id,code,status', 'histories' => fn ($query) => $query->latest('id')->limit(50)]);

        return $this->dataResponse(array_merge($this->summary($shipment), [
            'histories' => $shipment->histories->map(static fn ($history): array => [
                'id' => (int) $history->getKey(),
                'action' => (string) $history->action,
                'description' => (string) $history->description,
                'created_at' => $history->created_at?->toIso8601String(),
            ])->all(),
        ]));
    }

    /**
     * Delete one shipment of this store, the panel's delete action. The shipment
     * row goes; the order itself, its items and its payment stay untouched.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! filter_var($request->input('confirm_delete'), FILTER_VALIDATE_BOOLEAN)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting a shipment is permanent. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['shipment_id' => $id]
            );
        }

        $shipment = $this->shipmentFor($request, $id);

        if (! $shipment) {
            return $this->errorResponse('shipment_not_found', sprintf('No shipment with id %d for your store.', $id), 404);
        }

        try {
            $orderId = (int) $shipment->order_id;
            $shipment->delete();
        } catch (Throwable $exception) {
            return $this->errorResponse('shipment_delete_failed', 'The shipment could not be deleted: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse([
            'id' => $id,
            'order_id' => $orderId,
            'deleted' => true,
        ]);
    }

    protected function shipmentFor(Request $request, int $id): ?Shipment
    {
        $store = VendorContext::store($request);

        return Shipment::query()
            ->whereKey($id)
            ->whereHas('order', fn (Builder $builder) => $builder->where('store_id', $store->getKey()))
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary(Shipment $shipment): array
    {
        return [
            'id' => (int) $shipment->getKey(),
            'order_id' => (int) $shipment->order_id,
            'order_code' => (string) ($shipment->order?->code ?? ''),
            'status' => (string) $shipment->getRawOriginal('status'),
            'code' => get_shipment_code($shipment->getKey()),
            'tracking_id' => $shipment->tracking_id,
            'shipping_company_name' => $shipment->shipping_company_name,
            'tracking_link' => $shipment->tracking_link,
            'note' => $shipment->note,
            'cod_status' => $shipment->getRawOriginal('cod_status'),
            'date_shipped' => $shipment->date_shipped?->toIso8601String(),
            'estimate_date_shipped' => $shipment->estimate_date_shipped?->toIso8601String(),
            'created_at' => $shipment->created_at?->toIso8601String(),
        ];
    }
}
