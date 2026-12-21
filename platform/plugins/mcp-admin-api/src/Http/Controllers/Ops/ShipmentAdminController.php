<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Enums\ShippingCodStatusEnum;
use Botble\Ecommerce\Enums\ShippingStatusEnum;
use Botble\Ecommerce\Models\OrderHistory;
use Botble\Ecommerce\Models\Shipment;
use Botble\Ecommerce\Models\ShipmentHistory;
use Botble\Ecommerce\Supports\OrderHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Ecommerce → Shipments.
 *
 * The panel's shipment screen edits the tracking fields and moves a shipment
 * between shipping and COD statuses. Status changes also write the shipment and
 * order histories the panel writes, so a tool call leaves the same audit trail.
 * Marking a COD payment completed confirms the order's payment, which is a money
 * change and therefore needs confirm_financial_action.
 */
class ShipmentAdminController extends OpsController
{
    protected const PERMISSION_READ = 'ecommerce.shipments.index';

    protected const PERMISSION_UPDATE = 'ecommerce.shipments.edit';

    protected const PERMISSION_DELETE = 'ecommerce.shipments.destroy';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'shipment')) {
            return $denied;
        }

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(ShippingStatusEnum::values())],
            'cod_status' => ['nullable', Rule::in(ShippingCodStatusEnum::values())],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = Shipment::query()
            ->with(['order', 'histories'])
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['cod_status']), fn ($query) => $query->where('cod_status', $filters['cod_status']))
            ->when(! empty($filters['order_id']), fn ($query) => $query->where('order_id', $filters['order_id']))
            ->when(! empty($filters['search']), function ($query) use ($filters): void {
                $query->where(function ($query) use ($filters): void {
                    $term = '%'.$filters['search'].'%';
                    $query->where('tracking_id', 'like', $term)
                        ->orWhere('shipping_company_name', 'like', $term);
                });
            })
            ->latest('id');

        $total = (clone $query)->count();

        return response()->json([
            'data' => [
                'shipments' => $query->forPage($pagination['page'], $pagination['per_page'])->get(),
                'statuses' => ShippingStatusEnum::values(),
                'cod_statuses' => ShippingCodStatusEnum::values(),
            ],
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'shipment', $id)) {
            return $denied;
        }

        $shipment = Shipment::query()->with(['order', 'histories'])->find($id);

        if (! $shipment) {
            return $this->errorResponse('shipment_not_found', sprintf('No shipment with id %d.', $id), 404, ['id' => $id]);
        }

        return response()->json(['data' => ['shipment' => $shipment]]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_UPDATE, 'shipment', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $shipment = Shipment::query()->find($id);

        if (! $shipment) {
            return $this->reject($request, 'shipment', $id, 'shipment_not_found', sprintf('No shipment with id %d.', $id), 404, [], $key);
        }

        $validated = $request->validate([
            'tracking_id' => ['nullable', 'string', 'max:255'],
            'shipping_company_name' => ['nullable', 'string', 'max:255'],
            'tracking_link' => ['nullable', 'string', 'max:255'],
            'estimate_date_shipped' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'store_id' => ['nullable', 'integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $dryRun = $this->isDryRun($request);
        $before = $shipment->only(['tracking_id', 'shipping_company_name', 'tracking_link', 'estimate_date_shipped', 'note', 'store_id']);
        $after = array_merge($before, array_intersect_key($validated, $before));

        if ($dryRun) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $shipment->fill(array_intersect_key($validated, $before))->save();

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $shipment->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_DELETE, 'shipment', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'shipment',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $shipment = Shipment::query()->find($id);

        if (! $shipment) {
            return $this->reject($request, 'shipment', $id, 'shipment_not_found', sprintf('No shipment with id %d.', $id), 404, [], $key);
        }

        $before = $shipment->only(['order_id', 'status', 'cod_status', 'tracking_id']);

        if ($dryRun) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $shipment->delete();

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_UPDATE, 'shipment', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(ShippingStatusEnum::values())],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $shipment = Shipment::query()->find($id);

        if (! $shipment) {
            return $this->reject($request, 'shipment', $id, 'shipment_not_found', sprintf('No shipment with id %d.', $id), 404, [], $key);
        }

        $before = ['status' => $shipment->status?->getValue()];
        $after = ['status' => $validated['status']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $previous = $shipment->toArray();
        $shipment->status = $validated['status'];
        $shipment->save();

        $status = $shipment->status;
        $userId = (int) (Auth::id() ?? 0);
        $description = trans('plugins/ecommerce::shipping.changed_shipping_status', ['status' => $status->label()]);

        ShipmentHistory::query()->create([
            'action' => 'update_status',
            'description' => $description,
            'shipment_id' => $shipment->getKey(),
            'order_id' => $shipment->order_id,
            'user_id' => $userId,
        ]);

        OrderHistory::query()->create([
            'action' => 'UPDATE_SHIPPING_STATUS',
            'description' => $description,
            'order_id' => $shipment->order_id,
            'user_id' => $userId,
        ]);

        if ($status->getValue() === ShippingStatusEnum::DELIVERED) {
            $shipment->date_shipped = Carbon::now();
            $shipment->save();

            try {
                OrderHelper::shippingStatusDelivered($shipment, $request, $userId);
            } catch (Throwable $exception) {
                return $this->reject(
                    $request,
                    'shipment',
                    $id,
                    'shipping_status_delivery_failed',
                    $exception->getMessage(),
                    502,
                    $after,
                    $key
                );
            }
        }

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $shipment->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateCodStatus(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_UPDATE, 'shipment', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(ShippingCodStatusEnum::values())],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_financial_action' => ['nullable', 'boolean'],
        ]);

        $shipment = Shipment::query()->find($id);

        if (! $shipment) {
            return $this->reject($request, 'shipment', $id, 'shipment_not_found', sprintf('No shipment with id %d.', $id), 404, [], $key);
        }

        $dryRun = $this->isDryRun($request);
        $before = ['cod_status' => $shipment->cod_status?->getValue()];
        $after = ['cod_status' => $validated['status']];

        if ($dryRun) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $confirmsPayment = $validated['status'] === ShippingCodStatusEnum::COMPLETED;

        if ($confirmsPayment && ! $request->boolean('confirm_financial_action', false)) {
            return $this->reject(
                $request,
                'shipment',
                $id,
                'financial_confirmation_required',
                'Marking a COD payment completed also confirms the order payment. Resend with confirm_financial_action=true after a human approved it.',
                422,
                $after,
                $key
            );
        }

        $shipment->cod_status = $validated['status'];
        $shipment->save();

        if ($confirmsPayment && $shipment->order) {
            OrderHelper::confirmPayment($shipment->order);
        }

        $userId = (int) (Auth::id() ?? 0);
        $description = trans('plugins/ecommerce::shipping.updated_cod_status_by', ['status' => $shipment->cod_status->label()]);

        ShipmentHistory::query()->create([
            'action' => 'update_cod_status',
            'description' => $description,
            'shipment_id' => $shipment->getKey(),
            'order_id' => $shipment->order_id,
            'user_id' => $userId,
        ]);

        OrderHistory::query()->create([
            'action' => 'UPDATE_COD_STATUS',
            'description' => $description,
            'order_id' => $shipment->order_id,
            'user_id' => $userId,
        ]);

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $shipment->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
