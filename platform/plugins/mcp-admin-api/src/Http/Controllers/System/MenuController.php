<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Menu\Models\Menu;
use Botble\Menu\Models\MenuNode;
use Botble\Support\Services\Cache\Cache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menu management: menus, their locations and their node tree.
 *
 * Nodes are written with the MenuNode model, so Botble's title/url casts and
 * cache flush still apply; the tree is replaced as a whole when `items` is sent.
 */
class MenuController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'menus.index', 'menu')) {
            return $denied;
        }

        $menus = Menu::query()->orderBy('name')->get();

        $data = $menus->map(fn (Menu $menu): array => $this->snapshot($menu, (bool) $request->boolean('include_items', true)))->all();

        return response()->json([
            'count' => count($data),
            'menus' => $data,
            'locations' => $this->menuLocations(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'menus.index', 'menu', $id)) {
            return $denied;
        }

        $menu = Menu::query()->find($id);

        if (! $menu) {
            return $this->errorResponse('menu_not_found', sprintf('No menu with id %d.', $id), 404);
        }

        return response()->json(['data' => $this->snapshot($menu, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'menus.create', 'menu')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'menu');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $this->validatePayload($request, $key, true);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'menu', null, $key, true, [], $validated);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $validated,
                'data' => $validated,
            ]);
        }

        $menu = new Menu;
        $menu->fill([
            'name' => $validated['name'],
            'slug' => $validated['slug'] ?? null,
            'status' => $validated['status'],
        ]);
        $menu->save();

        $this->syncLocations($menu, (array) ($validated['locations'] ?? []));

        if (array_key_exists('items', $validated)) {
            $this->syncNodes($menu, (array) $validated['items']);
        }

        $this->flushMenuCache();

        $this->auditSuccess($request, 'menu', (int) $menu->getKey(), $key, false, [], $this->snapshot($menu, true));

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $this->snapshot($menu, true),
            'data' => $this->snapshot($menu, true),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'menus.edit', 'menu', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'menu', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $menu = Menu::query()->find($id);

        if (! $menu) {
            return $this->reject($request, 'menu', $id, 'menu_not_found', sprintf('No menu with id %d.', $id), 404, [], $key);
        }

        $validated = $this->validatePayload($request, $key, false);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $before = $this->snapshot($menu, true);
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $after = array_merge($before, Arr::only($validated, ['name', 'slug', 'status', 'locations']));

            if (array_key_exists('items', $validated)) {
                $after['items'] = $validated['items'];
            }

            $this->auditSuccess($request, 'menu', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $menu->fill(Arr::only($validated, ['name', 'slug', 'status']));
        $menu->save();

        if (array_key_exists('locations', $validated)) {
            $this->syncLocations($menu, (array) $validated['locations']);
        }

        if (array_key_exists('items', $validated)) {
            $this->syncNodes($menu, (array) $validated['items']);
        }

        $this->flushMenuCache();

        $menu->refresh();

        $this->auditSuccess($request, 'menu', $id, $key, false, $before, $this->snapshot($menu, true));

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $this->snapshot($menu, true),
            'data' => $this->snapshot($menu, true),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'menus.destroy', 'menu', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'menu', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $menu = Menu::query()->find($id);

        if (! $menu) {
            return $this->reject($request, 'menu', $id, 'menu_not_found', sprintf('No menu with id %d.', $id), 404, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'menu', $id, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        $before = $this->snapshot($menu, true);

        if ($dryRun) {
            $this->auditSuccess($request, 'menu', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['deleted' => false, 'id' => $id],
            ]);
        }

        $menu->delete();
        $this->flushMenuCache();

        $this->auditSuccess($request, 'menu', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['deleted' => true, 'id' => $id],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    protected function validatePayload(Request $request, string $key, bool $isCreate): array|JsonResponse
    {
        $name = $request->input('name');

        if ($isCreate && (! is_string($name) || trim($name) === '')) {
            return $this->reject($request, 'menu', null, 'name_required', 'A menu name is required.', 422, [], $key);
        }

        if ($name !== null && (! is_string($name) || mb_strlen($name) > 255)) {
            return $this->reject($request, 'menu', null, 'invalid_name', 'The menu name must be a string of at most 255 characters.', 422, [], $key);
        }

        $status = (string) $request->input('status', BaseStatusEnum::PUBLISHED);
        $allowedStatuses = array_values(BaseStatusEnum::toArray());

        if (! in_array($status, $allowedStatuses, true)) {
            return $this->reject(
                $request,
                'menu',
                null,
                'invalid_status',
                'The menu status must be one of: '.implode(', ', $allowedStatuses).'.',
                422,
                ['allowed_statuses' => $allowedStatuses],
                $key
            );
        }

        $items = $request->input('items');

        if ($items !== null && ! is_array($items)) {
            return $this->reject($request, 'menu', null, 'invalid_items', 'items must be an array of menu nodes.', 422, [], $key);
        }

        $locations = $request->input('locations');

        if ($locations !== null && ! is_array($locations)) {
            return $this->reject($request, 'menu', null, 'invalid_locations', 'locations must be an array of location names.', 422, [], $key);
        }

        $payload = [
            'name' => $name,
            'slug' => $request->input('slug'),
            'status' => $status,
        ];

        if ($locations !== null) {
            $payload['locations'] = array_values(array_filter(array_map('strval', $locations)));
        }

        if ($items !== null) {
            $payload['items'] = $items;
        }

        return array_filter($payload, fn (mixed $value): bool => $value !== null);
    }

    /**
     * Replace the menu node tree. Nodes with an id that belong to the menu are
     * updated in place so their url/title metadata survives; everything else is
     * removed.
     *
     * @param  array<int, mixed>  $items
     */
    protected function syncNodes(Menu $menu, array $items): void
    {
        $kept = $this->writeBranch($menu, $items, 0);

        MenuNode::query()
            ->where('menu_id', $menu->getKey())
            ->whereNotIn('id', $kept === [] ? [0] : $kept)
            ->delete();
    }

    /**
     * @param  array<int, mixed>  $items
     * @return int[] Ids of every node kept in this branch.
     */
    protected function writeBranch(Menu $menu, array $items, int $parentId): array
    {
        $kept = [];
        $position = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $children = (array) ($item['children'] ?? []);

            $id = isset($item['id']) ? (int) $item['id'] : 0;
            $node = $id > 0
                ? MenuNode::query()->where('menu_id', $menu->getKey())->find($id)
                : null;

            if (! $node) {
                $node = new MenuNode;
                $node->menu_id = $menu->getKey();
            }

            $referenceType = $item['reference_type'] ?? null;
            $isCustomLink = $referenceType === null || $referenceType === '' || $referenceType === 'custom-link';

            $node->fill([
                'title' => $item['title'] ?? null,
                'url' => $isCustomLink ? str_replace('&amp;', '&', (string) ($item['url'] ?? '')) : ($item['url'] ?? null),
                'reference_type' => $isCustomLink ? null : (string) $referenceType,
                'reference_id' => $isCustomLink ? 0 : (int) ($item['reference_id'] ?? 0),
                'target' => $item['target'] ?? '_self',
                'css_class' => $item['css_class'] ?? null,
                'icon_font' => $item['icon_font'] ?? null,
                'parent_id' => $parentId,
                'position' => $position,
                'has_child' => $children !== [],
            ]);

            $node->save();

            $position++;
            $kept[] = (int) $node->getKey();

            if ($children !== []) {
                $kept = array_merge($kept, $this->writeBranch($menu, $children, (int) $node->getKey()));
            }
        }

        return $kept;
    }

    /**
     * @param  string[]  $locations
     */
    protected function syncLocations(Menu $menu, array $locations): void
    {
        if (! class_exists(\Botble\Menu\Models\MenuLocation::class)) {
            return;
        }

        try {
            \Botble\Menu\Models\MenuLocation::query()
                ->where('menu_id', $menu->getKey())
                ->whereNotIn('location', $locations === [] ? [''] : $locations)
                ->delete();

            foreach ($locations as $location) {
                \Botble\Menu\Models\MenuLocation::query()->firstOrCreate([
                    'menu_id' => $menu->getKey(),
                    'location' => (string) $location,
                ]);
            }
        } catch (Throwable) {
            // Locations are cosmetic: a missing table must not fail a menu write.
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Menu $menu, bool $includeItems): array
    {
        $data = [
            'id' => (int) $menu->getKey(),
            'name' => (string) $menu->name,
            'slug' => $menu->slug,
            'status' => $menu->status?->getValue(),
            'locations' => $this->locationsFor($menu),
        ];

        if ($includeItems) {
            $data['items'] = $this->tree($menu);
        }

        return $data;
    }

    /**
     * @return string[]
     */
    protected function locationsFor(Menu $menu): array
    {
        try {
            return DB::table('menu_locations')
                ->where('menu_id', $menu->getKey())
                ->pluck('location')
                ->map(fn ($location): string => (string) $location)
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Locations the active theme registers for menus.
     *
     * @return string[]
     */
    protected function menuLocations(): array
    {
        try {
            return array_keys((array) \Botble\Menu\Facades\Menu::getMenuLocations());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function tree(Menu $menu): array
    {
        $nodes = MenuNode::query()
            ->where('menu_id', $menu->getKey())
            ->orderBy('position')
            ->get();

        $grouped = $nodes->groupBy(fn (MenuNode $node): int => (int) ($node->parent_id ?? 0));

        return $this->branch($grouped, 0);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, MenuNode>>  $grouped
     * @return array<int, array<string, mixed>>
     */
    protected function branch($grouped, int $parentId): array
    {
        $items = [];

        foreach ($grouped->get($parentId, collect()) as $node) {
            $id = (int) $node->getKey();

            $items[] = [
                'id' => $id,
                'title' => (string) $node->title,
                'url' => (string) $node->url,
                'reference_type' => $node->reference_type,
                'reference_id' => $node->reference_id !== null ? (int) $node->reference_id : null,
                'target' => $node->target,
                'css_class' => $node->css_class,
                'icon_font' => $node->icon_font,
                'position' => (int) $node->position,
                'children' => $this->branch($grouped, $id),
            ];
        }

        return $items;
    }

    protected function flushMenuCache(): void
    {
        try {
            Cache::make(Menu::class)->flush();
        } catch (Throwable) {
            // Cache flush must never fail an applied menu write.
        }
    }
}
