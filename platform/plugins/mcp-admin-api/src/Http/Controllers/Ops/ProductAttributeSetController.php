<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Models\ProductAttributeSet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Products → Attributes → Attribute sets.
 *
 * The panel edits a set through ProductAttributeSetForm; the set itself, its slug
 * and its category links are the model's. A set carries the attributes that
 * belong to it, and those are created through the attribute endpoints, so this
 * controller only owns the set row and its category assignment.
 */
class ProductAttributeSetController extends OpsController
{
    protected const PERMISSION_READ = 'product-attribute-sets.index';

    protected const PERMISSION_CREATE = 'product-attribute-sets.create';

    protected const PERMISSION_UPDATE = 'product-attribute-sets.edit';

    protected const PERMISSION_DELETE = 'product-attribute-sets.destroy';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'attribute_set')) {
            return $denied;
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagination = $this->pagination($request);

        $query = ProductAttributeSet::query()
            ->withCount('attributes')
            ->when(! empty($filters['search']), fn ($query) => $query->where('title', 'like', '%'.$filters['search'].'%'))
            ->oldest('order')
            ->latest('id');

        $total = (clone $query)->count();

        return response()->json([
            'data' => ['attribute_sets' => $query->forPage($pagination['page'], $pagination['per_page'])->get()],
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'attribute_set', $id)) {
            return $denied;
        }

        $set = ProductAttributeSet::query()->with(['attributes', 'categories'])->find($id);

        if (! $set) {
            return $this->errorResponse('attribute_set_not_found', sprintf('No attribute set with id %d.', $id), 404, ['id' => $id]);
        }

        return response()->json(['data' => ['attribute_set' => $set]]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_CREATE, 'attribute_set')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'attribute_set');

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
            $this->auditSuccess($request, 'attribute_set', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $set = ProductAttributeSet::query()->create([
            'title' => $validated['title'],
            'slug' => $validated['slug'] ?? null,
            'order' => (int) ($validated['order'] ?? 0),
            'status' => $validated['status'] ?? BaseStatusEnum::PUBLISHED,
            'display_layout' => $validated['display_layout'] ?? 'dropdown',
            'is_searchable' => (bool) ($validated['is_searchable'] ?? false),
            'is_comparable' => (bool) ($validated['is_comparable'] ?? false),
            'is_use_in_product_listing' => (bool) ($validated['is_use_in_product_listing'] ?? false),
            'use_image_from_product_variation' => (bool) ($validated['use_image_from_product_variation'] ?? false),
        ]);

        if (! empty($validated['categories'])) {
            $set->categories()->sync($validated['categories']);
        }

        $this->auditSuccess($request, 'attribute_set', $set->getKey(), $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $after,
            'data' => $set->fresh()->load(['attributes', 'categories']),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_UPDATE, 'attribute_set', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'attribute_set', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $set = ProductAttributeSet::query()->find($id);

        if (! $set) {
            return $this->reject($request, 'attribute_set', $id, 'attribute_set_not_found', sprintf('No attribute set with id %d.', $id), 404, [], $key);
        }

        $validated = $request->validate($this->rules(false));
        $dryRun = $this->isDryRun($request);
        $before = $this->meta($set->toArray());
        $after = array_merge($before, $this->meta($validated));

        if ($dryRun) {
            $this->auditSuccess($request, 'attribute_set', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $set->fill(array_filter([
            'title' => $validated['title'] ?? null,
            'slug' => $validated['slug'] ?? null,
            'order' => $validated['order'] ?? null,
            'status' => $validated['status'] ?? null,
            'display_layout' => $validated['display_layout'] ?? null,
            'is_searchable' => $validated['is_searchable'] ?? null,
            'is_comparable' => $validated['is_comparable'] ?? null,
            'is_use_in_product_listing' => $validated['is_use_in_product_listing'] ?? null,
            'use_image_from_product_variation' => $validated['use_image_from_product_variation'] ?? null,
        ], fn ($value) => $value !== null))->save();

        if (isset($validated['categories'])) {
            $set->categories()->sync((array) $validated['categories']);
        }

        $this->auditSuccess($request, 'attribute_set', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $set->fresh()->load(['attributes', 'categories']),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_DELETE, 'attribute_set', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'attribute_set', $id);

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
                'attribute_set',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $set = ProductAttributeSet::query()->withCount('attributes')->find($id);

        if (! $set) {
            return $this->reject($request, 'attribute_set', $id, 'attribute_set_not_found', sprintf('No attribute set with id %d.', $id), 404, [], $key);
        }

        $before = $this->meta($set->toArray()) + ['attributes' => (int) $set->attributes_count];

        if ($dryRun) {
            $this->auditSuccess($request, 'attribute_set', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $set->delete();

        $this->auditSuccess($request, 'attribute_set', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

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
            'title' => [$presence, 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'order' => ['nullable', 'integer', 'min:0', 'max:127'],
            'status' => ['nullable', Rule::in(BaseStatusEnum::values())],
            'display_layout' => ['nullable', 'string', 'in:dropdown,text,visual'],
            'is_searchable' => ['nullable', 'boolean'],
            'is_comparable' => ['nullable', 'boolean'],
            'is_use_in_product_listing' => ['nullable', 'boolean'],
            'use_image_from_product_variation' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function meta(array $values): array
    {
        return array_intersect_key($values, array_flip([
            'title',
            'slug',
            'order',
            'status',
            'display_layout',
            'is_searchable',
            'is_comparable',
            'is_use_in_product_listing',
            'use_image_from_product_variation',
            'categories',
        ]));
    }
}
