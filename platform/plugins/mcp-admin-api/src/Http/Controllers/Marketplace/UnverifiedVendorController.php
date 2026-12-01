<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Marketplace\Models\Vendor;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The vendor verification queue: customers who registered a store but whose
 * documents have not been approved yet.
 *
 * The route actions are named approveVendor()/rejectVendor(), not approve()/reject(),
 * because HandlesAdminWrite already declares a protected reject() helper for
 * rejected writes; a public reject() action shadowed it and the helper's own calls
 * resolved back to the action, recursing until the process ran out of memory.
 *
 * Approve reuses Vendor::verify(), the same model method the panel calls. Reject
 * mirrors UnverifiedVendorController::rejectVendor: the customer stops being a
 * vendor, the uploaded certificate and government id are deleted from the local
 * disk and the store is removed. That is destructive, so it needs the delete
 * confirmation gate.
 */
class UnverifiedVendorController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.unverified-vendors.index', 'vendor')) {
            return $denied;
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Vendor::query()
            ->unverified()
            ->withStore()
            ->with(['store' => fn ($store) => $store->select(['id', 'customer_id', 'name', 'email', 'status', 'created_at'])]);

        if (! empty($validated['search'])) {
            $search = (string) $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $vendors = $query
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->through(fn (Vendor $vendor): array => $this->snapshot($vendor));

        return response()->json([
            'data' => $vendors->items(),
            'meta' => [
                'current_page' => $vendors->currentPage(),
                'last_page' => $vendors->lastPage(),
                'per_page' => $vendors->perPage(),
                'total' => $vendors->total(),
            ],
        ]);
    }

    public function approveVendor(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.unverified-vendors.edit', 'vendor', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'vendor', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $vendor = Vendor::query()->unverified()->find($id);

        if (! $vendor instanceof Vendor) {
            return $this->reject(
                $request,
                'vendor',
                $id,
                'vendor_not_found_or_verified',
                sprintf('No unverified vendor with id %d. An already verified vendor is edited on the customer screen instead.', $id),
                422,
                [],
                $key
            );
        }

        $before = $this->snapshot($vendor);
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'vendor', $id, $key, true, $before, ['vendor_verified_at' => 'now']);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => ['vendor_verified_at' => 'now'],
                'data' => $before,
            ]);
        }

        try {
            $vendor->verify();
        } catch (Throwable $exception) {
            return $this->reject($request, 'vendor', $id, 'vendor_verify_failed', $exception->getMessage(), 500, [], $key);
        }

        $state = $this->snapshot($vendor->refresh());

        $this->auditSuccess($request, 'vendor', $id, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => $state,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function rejectVendor(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.unverified-vendors.edit', 'vendor', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'vendor', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $vendor = Vendor::query()->unverified()->find($id);

        if (! $vendor instanceof Vendor) {
            return $this->reject(
                $request,
                'vendor',
                $id,
                'vendor_not_found_or_verified',
                sprintf('No unverified vendor with id %d.', $id),
                422,
                [],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'vendor',
                $id,
                'delete_confirmation_required',
                'Rejecting deletes the store and its uploaded documents. Re-run with dry_run=false and confirm_delete=true after a human approved it.',
                422,
                ['store_id' => $vendor->store?->getKey()],
                $key
            );
        }

        $before = $this->snapshot($vendor);

        if ($dryRun) {
            $this->auditSuccess($request, 'vendor', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => $before,
                'would_delete' => [
                    'store_id' => $vendor->store?->getKey(),
                    'certificate_file' => $vendor->store?->certificate_file,
                    'government_id_file' => $vendor->store?->government_id_file,
                ],
            ]);
        }

        try {
            DB::transaction(function () use ($vendor): void {
                $vendor->is_vendor = false;
                $vendor->save();

                $store = $vendor->store;
                $disk = Storage::disk('local');

                foreach (['certificate_file', 'government_id_file'] as $column) {
                    $file = $store?->{$column};

                    if (is_string($file) && $file !== '' && $disk->exists($file)) {
                        $disk->delete($file);
                    }
                }

                $store?->delete();
            });
        } catch (Throwable $exception) {
            return $this->reject($request, 'vendor', $id, 'vendor_reject_failed', $exception->getMessage(), 500, [], $key);
        }

        $this->auditSuccess($request, 'vendor', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'rejected' => true, 'store_deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Vendor $vendor): array
    {
        $store = $vendor->store;

        return [
            'id' => (int) $vendor->getKey(),
            'name' => (string) $vendor->name,
            'email' => $vendor->email,
            'vendor_verified_at' => $vendor->vendor_verified_at?->toDateTimeString(),
            'store' => $store ? [
                'id' => (int) $store->getKey(),
                'name' => (string) $store->name,
                'email' => $store->email,
                'status' => $store->status?->getValue(),
                'created_at' => (string) $store->created_at,
            ] : null,
            'has_certificate_file' => (bool) $store?->certificate_file,
            'has_government_id_file' => (bool) $store?->government_id_file,
        ];
    }
}
