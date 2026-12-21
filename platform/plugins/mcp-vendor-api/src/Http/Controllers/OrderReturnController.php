<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Enums\OrderReturnStatusEnum;
use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Ecommerce\Facades\OrderReturnHelper;
use Botble\Ecommerce\Models\OrderReturn;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Requests\UpdateOrderReturnRequest;
use Botble\McpVendorApi\Http\Resources\OrderReturnResource;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Return requests opened against this store. The status change runs through
 * OrderReturnHelper::updateReturnOrder(), which restocks the returned items,
 * writes the return history and notifies the customer — the same path the vendor
 * dashboard uses, so stock and money are never handled by this plugin.
 */
class OrderReturnController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function index(Request $request)
    {
        if (! EcommerceHelper::isOrderReturnEnabled()) {
            return $this->errorResponse('order_return_disabled', 'Order returns are disabled on this marketplace.', 404);
        }

        $store = VendorContext::store($request);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(OrderReturnStatusEnum::class))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = OrderReturn::query()
            ->where('store_id', $store->getKey())
            ->with('items');

        if (! empty($validated['status'])) {
            $query->where('return_status', $validated['status']);
        }

        $returns = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return OrderReturnResource::collection($returns);
    }

    public function show(Request $request, int $id)
    {
        if (! EcommerceHelper::isOrderReturnEnabled()) {
            return $this->errorResponse('order_return_disabled', 'Order returns are disabled on this marketplace.', 404);
        }

        $return = $this->returnFor($request, $id);

        if (! $return) {
            return $this->errorResponse('return_not_found', sprintf('No return request with id %d for your store.', $id), 404);
        }

        $return->load(['items', 'order']);

        return new OrderReturnResource($return);
    }

    public function update(UpdateOrderReturnRequest $request, int $id)
    {
        if (! EcommerceHelper::isOrderReturnEnabled()) {
            return $this->errorResponse('order_return_disabled', 'Order returns are disabled on this marketplace.', 404);
        }

        $return = $this->returnFor($request, $id);

        if (! $return) {
            return $this->errorResponse('return_not_found', sprintf('No return request with id %d for your store.', $id), 404);
        }

        $data = $request->validated();
        $current = $return->return_status?->getValue();

        if ($current === $data['return_status']) {
            return $this->errorResponse(
                'return_status_unchanged',
                sprintf('This return request is already %s.', $current),
                422,
                ['return_id' => (int) $return->getKey()]
            );
        }

        if (in_array($current, [OrderReturnStatusEnum::COMPLETED, OrderReturnStatusEnum::CANCELED], true)) {
            return $this->errorResponse(
                'return_status_locked',
                sprintf('A return request that is already %s cannot change status again.', $current),
                422,
                ['return_id' => (int) $return->getKey()]
            );
        }

        try {
            [$updated, $return] = $this->applyStatus($return, $data);
        } catch (Throwable $exception) {
            return $this->errorResponse('return_status_write_failed', 'The return status could not be saved: '.$exception->getMessage(), 500);
        }

        if (! $updated) {
            return $this->errorResponse('return_status_write_failed', 'The return status could not be saved.', 500);
        }

        $return->load(['items', 'order']);

        return $this->dataResponse((new OrderReturnResource($return))->resolve($request));
    }

    /**
     * Delete one return request of this store, the panel's delete action. The
     * record goes; its order, items and refunds stay as they are.
     */
    public function destroy(Request $request, int $id)
    {
        if (! EcommerceHelper::isOrderReturnEnabled()) {
            return $this->errorResponse('order_return_disabled', 'Order returns are disabled on this marketplace.', 404);
        }

        if (! filter_var($request->input('confirm_delete'), FILTER_VALIDATE_BOOLEAN)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting a return request is permanent. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['return_id' => $id]
            );
        }

        $return = $this->returnFor($request, $id);

        if (! $return) {
            return $this->errorResponse('return_not_found', sprintf('No return request with id %d for your store.', $id), 404);
        }

        try {
            $return->delete();
        } catch (Throwable $exception) {
            return $this->errorResponse('return_delete_failed', 'The return request could not be deleted: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse([
            'id' => $id,
            'deleted' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: OrderReturn}
     */
    protected function applyStatus(OrderReturn $return, array $data): array
    {
        [$status, $updated] = OrderReturnHelper::updateReturnOrder($return, [
            'return_status' => $data['return_status'],
            'description' => $data['description'] ?? null,
        ]);

        return [(bool) $status, $updated instanceof OrderReturn ? $updated : $return];
    }

    protected function returnFor(Request $request, int $id): ?OrderReturn
    {
        $store = VendorContext::store($request);

        return OrderReturn::query()
            ->where('store_id', $store->getKey())
            ->find($id);
    }
}
