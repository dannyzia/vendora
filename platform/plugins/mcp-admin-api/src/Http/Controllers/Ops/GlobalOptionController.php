<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Models\GlobalOption;
use Botble\Ecommerce\Models\GlobalOptionValue;
use Botble\Ecommerce\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Products → Global options.
 *
 * Global options are the reusable option groups the product form attaches to a
 * product, so the panel keeps them in their own CRUD screen. They are read
 * through /global-options and written here; a live write needs an
 * Idempotency-Key, and deleting one needs confirm_delete.
 */
class GlobalOptionController extends OpsController
{
    protected const PERMISSION = 'products.index';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'global_option')) {
            return $denied;
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = GlobalOption::query()
            ->with('values')
            ->when(! empty($filters['search']), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
            ->latest('id');

        $total = (clone $query)->count();

        return response()->json([
            'data' => ['options' => $query->forPage($pagination['page'], $pagination['per_page'])->get()],
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'global_option', $id)) {
            return $denied;
        }

        $option = GlobalOption::query()->with('values')->find($id);

        if (! $option) {
            return $this->errorResponse('global_option_not_found', sprintf('No global option with id %d.', $id), 404, ['id' => $id]);
        }

        return response()->json([
            'data' => [
                'option' => $option,
                'used_by_products' => $this->usedByProducts($option),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'global_option')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'global_option');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate($this->rules(true));
        $dryRun = $this->isDryRun($request);
        $after = $this->meta($validated);

        if ($dryRun) {
            $this->auditSuccess($request, 'global_option', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $option = GlobalOption::query()->create([
            'name' => $validated['name'],
            'option_type' => $validated['option_type'],
            'required' => (bool) ($validated['required'] ?? false),
            'price_per_product' => (bool) ($validated['price_per_product'] ?? false),
        ]);

        $this->syncValues($option, $validated['values'] ?? []);

        $this->auditSuccess($request, 'global_option', $option->getKey(), $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $after,
            'data' => $option->fresh()->load('values'),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'global_option', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'global_option', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $option = GlobalOption::query()->find($id);

        if (! $option) {
            return $this->reject($request, 'global_option', $id, 'global_option_not_found', sprintf('No global option with id %d.', $id), 404, [], $key);
        }

        $validated = $request->validate($this->rules(false));
        $dryRun = $this->isDryRun($request);
        $before = $this->meta($option->toArray());
        $after = array_merge($before, $this->meta($validated));

        if ($dryRun) {
            $this->auditSuccess($request, 'global_option', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $option->fill(array_filter([
            'name' => $validated['name'] ?? null,
            'option_type' => $validated['option_type'] ?? null,
            'required' => $validated['required'] ?? null,
            'price_per_product' => $validated['price_per_product'] ?? null,
        ], fn ($value) => $value !== null))->save();

        if (isset($validated['values'])) {
            $this->syncValues($option, $validated['values']);
        }

        $this->auditSuccess($request, 'global_option', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $option->fresh()->load('values'),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'global_option', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'global_option', $id);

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
                'global_option',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $option = GlobalOption::query()->find($id);

        if (! $option) {
            return $this->reject($request, 'global_option', $id, 'global_option_not_found', sprintf('No global option with id %d.', $id), 404, [], $key);
        }

        $before = $this->meta($option->toArray());
        $products = $this->usedByProducts($option);

        if ($dryRun) {
            $this->auditSuccess($request, 'global_option', $id, $key, true, $before + ['used_by_products' => $products], []);

            return $this->writeResponse(true, $before + ['used_by_products' => $products], []);
        }

        $option->delete();

        $this->auditSuccess($request, 'global_option', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => [],
            'data' => ['deleted' => true, 'id' => $id, 'detached_from_products' => $products],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(bool $creating): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'option_type' => [$presence, 'string', 'max:255'],
            'required' => ['nullable', 'boolean'],
            'price_per_product' => ['nullable', 'boolean'],
            'values' => ['nullable', 'array'],
            'values.*.option_value' => ['required_with:values', 'string', 'max:255'],
            'values.*.affect_price' => ['nullable', 'numeric'],
            'values.*.affect_type' => ['nullable', 'string', 'in:fixed,percent'],
            'values.*.order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $values
     */
    protected function syncValues(GlobalOption $option, array $values): void
    {
        $option->values()->delete();

        foreach ($values as $index => $value) {
            $option->values()->save(new GlobalOptionValue([
                'option_value' => $value['option_value'],
                'affect_price' => (float) ($value['affect_price'] ?? 0),
                'affect_type' => $value['affect_type'] ?? 'fixed',
                'order' => (int) ($value['order'] ?? $index),
            ]));
        }
    }

    /**
     * @return array<int, int>
     */
    protected function usedByProducts(GlobalOption $option): array
    {
        if (! $this->hasOptionColumn()) {
            return [];
        }

        return Product::query()->where('options', 'like', '%"id":"'.$option->getKey().'"%')->pluck('id')->all();
    }

    protected function hasOptionColumn(): bool
    {
        return Product::query()->getConnection()->getSchemaBuilder()->hasColumn('ec_products', 'options');
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function meta(array $values): array
    {
        return array_intersect_key($values, array_flip([
            'name',
            'option_type',
            'required',
            'price_per_product',
            'values',
        ]));
    }
}
