<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\SpecificationAttribute;
use Botble\Ecommerce\Models\SpecificationGroup;
use Botble\Ecommerce\Models\SpecificationTable;
use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Requests\SaveSpecificationAttributeRequest;
use Botble\McpVendorApi\Http\Requests\SaveSpecificationGroupRequest;
use Botble\McpVendorApi\Http\Requests\SaveSpecificationTableRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * The product specification builders a vendor owns: groups (headings), the
 * attributes inside them and tables that order groups on a product page.
 *
 * The vendor dashboard scopes these rows by the author columns rather than by
 * store, so every query here filters on `author_type` = the Customer class and
 * `author_id` = the authenticated vendor. A row owned by somebody else is
 * therefore a 404, and a group referenced by id (from an attribute or a table) is
 * re-resolved through the same scope before it is used.
 */
class SpecificationController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function groups(Request $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $request->validate($this->paginationRules());

        $groups = $this->scopedGroups($vendor)
            ->withCount('specificationAttributes')
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return $this->dataResponse($this->paginated($groups, $groups->getCollection()
            ->map(fn (SpecificationGroup $group): array => $this->serializeGroup($group))
            ->values()
            ->all()));
    }

    public function storeGroup(SaveSpecificationGroupRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $group = new SpecificationGroup;
        $group->fill($request->validated());
        $group->author_type = Customer::class;
        $group->author_id = $vendor->getKey();
        $group->save();

        return $this->dataResponse($this->serializeGroup($group->refresh()), 201);
    }

    public function updateGroup(SaveSpecificationGroupRequest $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $group = $this->groupFor($vendor, $id);

        if (! $group) {
            return $this->groupNotFound($id);
        }

        $data = $request->validated();

        if ($data === []) {
            return $this->nothingToUpdate('Provide name or description.');
        }

        $group->fill($data);
        $group->save();

        return $this->dataResponse($this->serializeGroup($group->refresh()));
    }

    public function destroyGroup(Request $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $group = $this->groupFor($vendor, $id);

        if (! $group) {
            return $this->groupNotFound($id);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->deleteConfirmationRequired($id);
        }

        // The group model deletes its attributes on delete and detaches them from
        // products, so the count is reported instead of being left a mystery.
        $attributeCount = $group->specificationAttributes()->count();
        $group->delete();

        return $this->dataResponse([
            'id' => $id,
            'deleted' => true,
            'deleted_attributes' => $attributeCount,
        ]);
    }

    public function attributes(Request $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $validated = $request->validate(array_merge([
            'group_id' => ['nullable', 'integer', 'min:1'],
        ], $this->paginationRules()));

        $query = $this->scopedAttributes($vendor)->with(['group:id,name']);

        if (! empty($validated['group_id'])) {
            $groupId = (int) $validated['group_id'];

            if (! $this->groupFor($vendor, $groupId)) {
                return $this->invalidGroupId($groupId);
            }

            $query->where('group_id', $groupId);
        }

        $attributes = $query->orderBy('name')->paginate($this->perPage($request));

        return $this->dataResponse($this->paginated($attributes, $attributes->getCollection()
            ->map(fn (SpecificationAttribute $attribute): array => $this->serializeAttribute($attribute))
            ->values()
            ->all()));
    }

    public function storeAttribute(SaveSpecificationAttributeRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $data = $request->validated();

        $group = $this->groupFor($vendor, (int) $data['group_id']);

        if (! $group) {
            return $this->invalidGroupId((int) $data['group_id']);
        }

        $attribute = new SpecificationAttribute;
        $attribute->fill([
            'group_id' => $group->getKey(),
            'name' => $data['name'],
            'type' => $data['type'],
            'default_value' => $data['default_value'] ?? null,
            'options' => $request->has('options') ? $request->optionList() : null,
        ]);
        $attribute->author_type = Customer::class;
        $attribute->author_id = $vendor->getKey();

        if ($error = $this->optionsError($attribute)) {
            return $error;
        }

        $attribute->save();

        return $this->dataResponse($this->serializeAttribute($attribute->refresh()->load('group:id,name')), 201);
    }

    public function updateAttribute(SaveSpecificationAttributeRequest $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $attribute = $this->attributeFor($vendor, $id);

        if (! $attribute) {
            return $this->errorResponse(
                'specification_attribute_not_found',
                sprintf('No specification attribute with id %d for this vendor.', $id),
                404
            );
        }

        $data = $request->validated();

        if ($data === []) {
            return $this->nothingToUpdate('Provide group_id, name, type, default_value or options.');
        }

        if (array_key_exists('group_id', $data)) {
            $group = $this->groupFor($vendor, (int) $data['group_id']);

            if (! $group) {
                return $this->invalidGroupId((int) $data['group_id']);
            }

            $attribute->group_id = $group->getKey();
        }

        $attribute->fill(array_filter([
            'name' => $data['name'] ?? null,
            'type' => $data['type'] ?? null,
            'default_value' => $data['default_value'] ?? null,
        ], static fn (mixed $value): bool => $value !== null));

        if (array_key_exists('default_value', $data) && $data['default_value'] === null) {
            $attribute->default_value = null;
        }

        if ($request->has('options')) {
            $attribute->options = $request->optionList();
        }

        if ($error = $this->optionsError($attribute)) {
            return $error;
        }

        $attribute->save();

        return $this->dataResponse($this->serializeAttribute($attribute->refresh()->load('group:id,name')));
    }

    public function destroyAttribute(Request $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $attribute = $this->attributeFor($vendor, $id);

        if (! $attribute) {
            return $this->errorResponse(
                'specification_attribute_not_found',
                sprintf('No specification attribute with id %d for this vendor.', $id),
                404
            );
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->deleteConfirmationRequired($id);
        }

        $attribute->delete();

        return $this->dataResponse(['id' => $id, 'deleted' => true]);
    }

    public function tables(Request $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $request->validate($this->paginationRules());

        $tables = $this->scopedTables($vendor)
            ->with('groups:id,name')
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return $this->dataResponse($this->paginated($tables, $tables->getCollection()
            ->map(fn (SpecificationTable $table): array => $this->serializeTable($table))
            ->values()
            ->all()));
    }

    public function storeTable(SaveSpecificationTableRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $data = $request->validated();

        $groupIds = $request->groupIds();

        if ($invalid = $this->foreignGroupIds($vendor, $groupIds)) {
            return $this->invalidGroupIds($invalid);
        }

        $table = new SpecificationTable;
        $table->fill(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $table->author_type = Customer::class;
        $table->author_id = $vendor->getKey();

        $table = DB::transaction(function () use ($table, $request, $groupIds): SpecificationTable {
            $table->save();

            if (array_key_exists('groups', $request->validated())) {
                $table->groups()->sync($this->pivot($groupIds, $request->groupOrder()));
            }

            return $table;
        });

        return $this->dataResponse($this->serializeTable($table->refresh()->load('groups:id,name')), 201);
    }

    public function updateTable(SaveSpecificationTableRequest $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $table = $this->tableFor($vendor, $id);

        if (! $table) {
            return $this->errorResponse(
                'specification_table_not_found',
                sprintf('No specification table with id %d for this vendor.', $id),
                404
            );
        }

        $data = $request->validated();
        $groupIds = $request->groupIds();

        if ($invalid = $this->foreignGroupIds($vendor, $groupIds)) {
            return $this->invalidGroupIds($invalid);
        }

        $fill = array_filter([
            'name' => $data['name'] ?? null,
            'description' => $data['description'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);

        if ($fill === [] && ! array_key_exists('groups', $data)) {
            return $this->nothingToUpdate('Provide name, description or groups.');
        }

        DB::transaction(function () use ($table, $fill, $request, $data, $groupIds): void {
            $table->fill($fill);
            $table->save();

            if (array_key_exists('groups', $data)) {
                $table->groups()->sync($this->pivot($groupIds, $request->groupOrder()));
            }
        });

        return $this->dataResponse($this->serializeTable($table->refresh()->load('groups:id,name')));
    }

    public function destroyTable(Request $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $table = $this->tableFor($vendor, $id);

        if (! $table) {
            return $this->errorResponse(
                'specification_table_not_found',
                sprintf('No specification table with id %d for this vendor.', $id),
                404
            );
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->deleteConfirmationRequired($id);
        }

        // The pivot rows carry no foreign key cascade, so they are removed with the
        // table instead of being left behind pointing at a deleted id.
        DB::transaction(function () use ($table): void {
            $table->groups()->detach();
            $table->delete();
        });

        return $this->dataResponse(['id' => $id, 'deleted' => true]);
    }

    protected function scopedGroups(Vendor $vendor): Builder
    {
        return SpecificationGroup::query()
            ->where('author_type', Customer::class)
            ->where('author_id', $vendor->getKey());
    }

    protected function scopedAttributes(Vendor $vendor): Builder
    {
        return SpecificationAttribute::query()
            ->where('author_type', Customer::class)
            ->where('author_id', $vendor->getKey());
    }

    protected function scopedTables(Vendor $vendor): Builder
    {
        return SpecificationTable::query()
            ->where('author_type', Customer::class)
            ->where('author_id', $vendor->getKey());
    }

    protected function groupFor(Vendor $vendor, int $id): ?SpecificationGroup
    {
        return $this->scopedGroups($vendor)->find($id);
    }

    protected function attributeFor(Vendor $vendor, int $id): ?SpecificationAttribute
    {
        return $this->scopedAttributes($vendor)->find($id);
    }

    protected function tableFor(Vendor $vendor, int $id): ?SpecificationTable
    {
        return $this->scopedTables($vendor)->find($id);
    }

    /**
     * Ids that are not groups of this vendor. An empty result means every id is
     * usable; it never reports back whether the foreign row exists.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    protected function foreignGroupIds(Vendor $vendor, array $ids): array
    {
        $ids = array_values(array_unique($ids));

        if ($ids === []) {
            return [];
        }

        $owned = $this->scopedGroups($vendor)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($value): int => (int) $value)
            ->all();

        return array_values(array_filter(
            $ids,
            static fn (int $id): bool => ! in_array($id, $owned, true)
        ));
    }

    /**
     * Pivot rows for a sync: the supplied order wins, otherwise the position in
     * the list is used so the dashboard's first-to-last order is preserved.
     *
     * @param  array<int, int>  $ids
     * @param  array<int, int>  $order
     * @return array<int, array{order: int}>
     */
    protected function pivot(array $ids, array $order): array
    {
        $pivot = [];

        foreach ($ids as $index => $groupId) {
            $pivot[$groupId] = ['order' => $order[$groupId] ?? $index];
        }

        return $pivot;
    }

    /**
     * A select or radio attribute without any option cannot be answered by a
     * vendor filling in a product, so it is refused before it is stored.
     */
    protected function optionsError(SpecificationAttribute $attribute): ?JsonResponse
    {
        if (! $attribute->hasOptions()) {
            return null;
        }

        if ((array) $attribute->options !== []) {
            return null;
        }

        return $this->errorResponse(
            'options_required',
            sprintf('An attribute of type %s needs at least one option.', $attribute->type?->getValue()),
            422,
            ['field' => 'options']
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function paginationRules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    protected function paginated(LengthAwarePaginator $paginator, array $rows): array
    {
        return [
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeGroup(SpecificationGroup $group): array
    {
        return [
            'id' => (int) $group->getKey(),
            'name' => (string) $group->name,
            'description' => $group->description,
            'attributes_count' => (int) ($group->specification_attributes_count ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeAttribute(SpecificationAttribute $attribute): array
    {
        return [
            'id' => (int) $attribute->getKey(),
            'group_id' => (int) $attribute->group_id,
            'group_name' => $attribute->group?->name,
            'name' => (string) $attribute->name,
            'type' => $attribute->type?->getValue(),
            'default_value' => $attribute->default_value,
            'options' => $attribute->getIdBasedOptions(),
            'requires_options' => $attribute->hasOptions(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeTable(SpecificationTable $table): array
    {
        $groups = $table->groups
            ->sortBy(fn (SpecificationGroup $group): int => (int) ($group->pivot->order ?? 0))
            ->map(fn (SpecificationGroup $group): array => [
                'id' => (int) $group->getKey(),
                'name' => (string) $group->name,
                'order' => (int) ($group->pivot->order ?? 0),
            ])
            ->values()
            ->all();

        return [
            'id' => (int) $table->getKey(),
            'name' => (string) $table->name,
            'description' => $table->description,
            'groups' => $groups,
        ];
    }

    protected function groupNotFound(int $id): JsonResponse
    {
        return $this->errorResponse(
            'specification_group_not_found',
            sprintf('No specification group with id %d for this vendor.', $id),
            404
        );
    }

    protected function invalidGroupId(int $id): JsonResponse
    {
        return $this->errorResponse(
            'invalid_group_id',
            'group_id must be a specification group of this vendor.',
            422,
            ['group_id' => $id]
        );
    }

    /**
     * @param  array<int, int>  $ids
     */
    protected function invalidGroupIds(array $ids): JsonResponse
    {
        return $this->errorResponse(
            'invalid_group_ids',
            'Every id must be a specification group of this vendor.',
            422,
            ['invalid_ids' => $ids]
        );
    }

    protected function nothingToUpdate(string $message): JsonResponse
    {
        return $this->errorResponse('nothing_to_update', $message, 422);
    }

    protected function deleteConfirmationRequired(int $id): JsonResponse
    {
        return $this->errorResponse(
            'delete_confirmation_required',
            'Deleting a specification row is permanent. Resend with confirm_delete=true after a human approved the delete.',
            422,
            ['id' => $id]
        );
    }
}
