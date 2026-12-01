<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\DeletedContentEvent;
use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Store deletion.
 *
 * Mirrors Botble\Marketplace\Http\Controllers\StoreController::destroy, which runs
 * DeleteResourceAction: the model is deleted and DeletedContentEvent fires. The blast
 * radius is the Store model's own `deleted` hook, not this controller:
 *
 *  - every product of the store is deleted (each one through Product::delete, so its
 *    own hooks run),
 *  - the store discounts are deleted,
 *  - finished orders keep their rows but lose the store reference (store_id is nulled),
 *  - the store upload folder (logo, cover, certificate, government id) is deleted from disk,
 *  - the store filter cache is forgotten.
 *
 * The dry run reports those counts before anything is touched.
 */
class StoreAdminController extends Controller
{
    use HandlesAdminWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.store.destroy', 'store', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $store = Store::query()->find($id);

        if (! $store) {
            return $this->reject($request, 'store', $id, 'store_not_found', sprintf('No store with id %d.', $id), 404, [], $key);
        }

        $productsCount = $store->products()->count();
        $discountsCount = $store->discounts()->count();
        $ordersCount = $store->orders()->count();

        $before = [
            'id' => (int) $store->getKey(),
            'name' => $store->name,
            'status' => $store->status?->getValue(),
            'customer_id' => $store->customer_id ? (int) $store->customer_id : null,
        ];

        $blastRadius = [
            'products_deleted' => $productsCount,
            'discounts_deleted' => $discountsCount,
            'orders_detached' => $ordersCount,
            'upload_folder_deleted' => (bool) $store->upload_folder,
        ];

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'store',
                $id,
                'delete_confirmation_required',
                'Live store deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved it. Deleting a store deletes all of its products, its discounts, its uploaded documents, and detaches its finished orders.',
                422,
                ['id' => $id] + $blastRadius,
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'store', $id, $key, true, $before, $blastRadius);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => array_merge($before, ['deleted' => true], $blastRadius),
                'data' => null,
            ]);
        }

        try {
            DB::transaction(function () use ($store, $request): void {
                $store->delete();

                DeletedContentEvent::dispatch(Store::class, $request, $store);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'store',
                $id,
                'store_delete_failed',
                'The store could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'store', $id, $key, false, $before, $blastRadius);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => array_merge($before, ['deleted' => true], $blastRadius),
            'data' => array_merge(['id' => $id, 'deleted' => true], $blastRadius),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
