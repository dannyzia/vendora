<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Ecommerce\Models\StoreLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ecommerce → Settings → Store locators.
 *
 * The panel keeps the store rows in a small modal CRUD and mirrors the primary
 * row into the store settings. Both surfaces write the same model here, and the
 * primary row is what the checkout and invoice templates read. A primary change
 * needs confirm_system_change because it rewrites those settings.
 */
class StoreLocatorAdminController extends OpsController
{
    protected const PERMISSION = 'ecommerce.settings.store-locators';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'store_locator')) {
            return $denied;
        }

        return response()->json([
            'data' => [
                'locators' => StoreLocator::query()->orderByDesc('is_primary')->oldest('id')->get(),
                'settings' => $this->storeSettings(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'store_locator')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store_locator');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate($this->rules());
        $dryRun = $this->isDryRun($request);
        $after = $validated;

        if ($dryRun) {
            $this->auditSuccess($request, 'store_locator', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $locator = StoreLocator::query()->create([...$validated, 'is_primary' => false]);

        $this->auditSuccess($request, 'store_locator', $locator->getKey(), $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $locator];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'store_locator', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store_locator', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $locator = StoreLocator::query()->find($id);

        if (! $locator) {
            return $this->reject($request, 'store_locator', $id, 'store_locator_not_found', sprintf('No store locator with id %d.', $id), 404, [], $key);
        }

        $validated = $request->validate($this->rules(false));
        $dryRun = $this->isDryRun($request);
        $before = $locator->only(array_keys($this->rules(false)));
        $after = array_merge($before, $validated);

        if ($dryRun) {
            $this->auditSuccess($request, 'store_locator', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $locator->update($validated);

        if ($locator->is_primary) {
            $this->syncPrimarySettings($locator);
        }

        $this->auditSuccess($request, 'store_locator', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $locator->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'store_locator', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store_locator', $id);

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
                'store_locator',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $locator = StoreLocator::query()->find($id);

        if (! $locator) {
            return $this->reject($request, 'store_locator', $id, 'store_locator_not_found', sprintf('No store locator with id %d.', $id), 404, [], $key);
        }

        if ($locator->is_primary) {
            return $this->reject(
                $request,
                'store_locator',
                $id,
                'primary_store_not_deletable',
                'The primary store supplies the store settings. Move the primary flag to another store first.',
                422,
                ['id' => $id],
                $key
            );
        }

        $before = $locator->only(['name', 'phone', 'address', 'is_primary']);

        if ($dryRun) {
            $this->auditSuccess($request, 'store_locator', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $locator->delete();

        $this->auditSuccess($request, 'store_locator', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updatePrimary(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'store_locator')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store_locator');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ]);

        $locator = StoreLocator::query()->find($validated['id']);

        if (! $locator) {
            return $this->reject($request, 'store_locator', (int) $validated['id'], 'store_locator_not_found', sprintf('No store locator with id %d.', $validated['id']), 404, [], $key);
        }

        $dryRun = $this->isDryRun($request);
        $before = $this->storeSettings();
        $after = $this->settingsFor($locator);

        if ($dryRun) {
            $this->auditSuccess($request, 'store_locator', $locator->getKey(), $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'store_locator', $locator->getKey(), $key)) {
            return $gate;
        }

        DB::transaction(function () use ($locator): void {
            StoreLocator::query()->whereKeyNot($locator->getKey())->update(['is_primary' => false]);
            $locator->update(['is_primary' => true]);
        });

        $this->syncPrimarySettings($locator);

        $this->auditSuccess($request, 'store_locator', $locator->getKey(), $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $locator->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(bool $creating = true): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:120'],
            'phone' => [$presence, 'string', 'max:30'],
            'country' => [$presence, 'string', 'max:120'],
            'state' => [$presence, 'string', 'max:120'],
            'city' => [$presence, 'string', 'max:120'],
            'address' => [$presence, 'string', 'max:120'],
            'zip_code' => ['nullable', 'string', 'max:20'],
            'is_shipping_location' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function storeSettings(): array
    {
        $prefix = EcommerceHelper::getSettingPrefix();

        return array_filter([
            'store_name' => setting($prefix.'store_name'),
            'store_phone' => setting($prefix.'store_phone'),
            'store_email' => setting($prefix.'store_email'),
            'store_address' => setting($prefix.'store_address'),
            'store_country' => setting($prefix.'store_country'),
            'store_state' => setting($prefix.'store_state'),
            'store_city' => setting($prefix.'store_city'),
            'store_zip_code' => setting($prefix.'store_zip_code'),
        ], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function settingsFor(StoreLocator $locator): array
    {
        return [
            'store_name' => $locator->name,
            'store_phone' => $locator->phone,
            'store_email' => $locator->email,
            'store_address' => $locator->address,
            'store_country' => $locator->country,
            'store_state' => $locator->state,
            'store_city' => $locator->city,
            'store_zip_code' => $locator->zip_code,
        ];
    }

    protected function syncPrimarySettings(StoreLocator $locator): void
    {
        $prefix = EcommerceHelper::getSettingPrefix();

        setting()->set(array_combine(
            array_map(fn (string $key): string => $prefix.$key, array_keys($this->settingsFor($locator))),
            array_values($this->settingsFor($locator))
        ))->save();
    }
}
