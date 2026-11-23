<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveStoreRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\SlugSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Marketplace store create/update. Status changes keep Botble's own behaviour,
 * which republishes or blocks the store's products on the model's updating hook.
 */
class StoreWriteController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function store(SaveStoreRequest $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(SaveStoreRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    protected function write(SaveStoreRequest $request, ?int $id): JsonResponse
    {
        $isCreate = $id === null;
        $permission = $isCreate ? 'marketplace.store.create' : 'marketplace.store.edit';

        if ($denied = $this->denyMissingPermission($request, $permission, 'store', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        $store = null;

        if (! $isCreate) {
            $store = Store::query()->find($id);

            if (! $store) {
                return $this->reject($request, 'store', $id, 'store_not_found', sprintf('No store with id %d.', $id), 404, [], $key);
            }
        }

        $before = $store ? $this->snapshot($store) : null;
        $after = $this->plan($before ?? [], $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'store', $id, $key, true, $before ?? [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use (&$store, $data): void {
                if (! $store) {
                    $store = new Store;
                }

                $store->fill(Arr::except($data, ['slug']));
                $store->save();

                SlugSync::ensure($store, 'name', is_string($data['slug'] ?? null) ? $data['slug'] : null);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'store',
                $id,
                'store_write_failed',
                'The store could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        /** @var Store $saved */
        $saved = $store;
        $saved->refresh();
        $afterState = $this->snapshot($saved);

        $this->auditSuccess($request, 'store', (int) $saved->getKey(), $key, false, $before ?? [], $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Store $store): array
    {
        return [
            'id' => (int) $store->getKey(),
            'name' => $store->name,
            'email' => $store->email,
            'phone' => $store->phone,
            'company' => $store->company,
            'address' => $store->address,
            'country' => $store->country,
            'state' => $store->state,
            'city' => $store->city,
            'zip_code' => $store->zip_code,
            'customer_id' => $store->customer_id !== null ? (int) $store->customer_id : null,
            'logo' => $store->logo,
            'logo_square' => $store->logo_square,
            'cover_image' => $store->cover_image,
            'status' => $store->status?->getValue(),
            'slug' => $store->slug ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function plan(array $before, array $data): array
    {
        $after = array_merge($before, Arr::except($data, ['slug']));

        if (is_string($data['slug'] ?? null) && trim($data['slug']) !== '') {
            $after['slug'] = trim($data['slug']);
        }

        return $after;
    }
}
