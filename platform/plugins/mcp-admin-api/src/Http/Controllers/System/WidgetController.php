<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Widget\Facades\WidgetGroup;
use Botble\Widget\Models\Widget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * Widget instances inside the active theme's sidebars.
 */
class WidgetController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'widgets.index', 'widget')) {
            return $denied;
        }

        $theme = $this->themeName();

        $widgets = Widget::query()
            ->where('theme', $theme)
            ->orderBy('sidebar_id')
            ->orderBy('position')
            ->get();

        $grouped = [];

        foreach ($widgets as $widget) {
            $grouped[$widget->sidebar_id][] = $this->snapshot($widget);
        }

        return response()->json([
            'theme' => $theme,
            'count' => $widgets->count(),
            'sidebars' => $this->sidebars(),
            'widgets' => $grouped === [] ? (object) [] : $grouped,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'widgets.index', 'widget')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'widget');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $sidebarId = $request->input('sidebar_id');
        $widgetId = $request->input('widget_id');

        if (! is_string($sidebarId) || trim($sidebarId) === '') {
            return $this->reject($request, 'widget', null, 'sidebar_required', 'sidebar_id is required.', 422, [], $key);
        }

        if (! is_string($widgetId) || trim($widgetId) === '') {
            return $this->reject($request, 'widget', null, 'widget_required', 'widget_id is required, e.g. text or recent-posts.', 422, [], $key);
        }

        $data = $request->input('data', []);
        $data = is_array($data) ? $data : [];

        $theme = $this->themeName();
        $position = $this->nextPosition($theme, $sidebarId);
        $dryRun = $request->boolean('dry_run', true);

        $after = [
            'theme' => $theme,
            'sidebar_id' => $sidebarId,
            'widget_id' => $widgetId,
            'position' => $position,
            'data' => $data,
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'widget', null, $key, true, [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $widget = Widget::query()->create([
            'widget_id' => $widgetId,
            'sidebar_id' => $sidebarId,
            'theme' => $theme,
            'position' => $position,
            'data' => $data,
        ]);

        $this->auditSuccess($request, 'widget', (int) $widget->getKey(), $key, false, [], $this->snapshot($widget));

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $this->snapshot($widget),
            'data' => $this->snapshot($widget),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'widgets.index', 'widget', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'widget', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $widget = Widget::query()->find($id);

        if (! $widget) {
            return $this->reject($request, 'widget', $id, 'widget_not_found', sprintf('No widget instance with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($widget);
        $changes = [];

        if ($request->has('data')) {
            $data = $request->input('data');
            $changes['data'] = is_array($data) ? $data : [];
        }

        if ($request->has('position')) {
            $changes['position'] = max((int) $request->input('position'), 0);
        }

        if ($request->has('sidebar_id')) {
            $sidebarId = (string) $request->input('sidebar_id');

            if ($sidebarId === '') {
                return $this->reject($request, 'widget', $id, 'sidebar_required', 'sidebar_id cannot be empty.', 422, [], $key);
            }

            $changes['sidebar_id'] = $sidebarId;
        }

        if ($changes === []) {
            return $this->reject($request, 'widget', $id, 'nothing_to_update', 'Provide data, position or sidebar_id.', 422, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);
        $after = array_merge($before, $changes);

        if ($dryRun) {
            $this->auditSuccess($request, 'widget', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $widget->fill($changes);
        $widget->save();

        $this->auditSuccess($request, 'widget', $id, $key, false, $before, $this->snapshot($widget));

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $this->snapshot($widget),
            'data' => $this->snapshot($widget),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function reorder(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'widgets.index', 'widget')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'widget');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $order = $request->input('order');

        if (! is_array($order) || $order === []) {
            return $this->reject($request, 'widget', null, 'order_required', 'Provide "order" as an array of widget ids in the new order.', 422, [], $key);
        }

        $theme = $this->themeName();
        $ids = array_values(array_map('intval', $order));

        $widgets = Widget::query()->where('theme', $theme)->whereIn('id', $ids)->get()->keyBy('id');

        if ($widgets->count() !== count($ids)) {
            return $this->reject(
                $request,
                'widget',
                null,
                'widget_not_found',
                'One or more widget ids do not exist in the active theme.',
                404,
                ['missing_ids' => array_values(array_diff($ids, $widgets->keys()->all()))],
                $key
            );
        }

        $before = $widgets->map(fn (Widget $widget): array => $this->snapshot($widget))->values()->all();
        $dryRun = $request->boolean('dry_run', true);

        $after = [];
        foreach ($ids as $position => $id) {
            $after[] = array_merge($this->snapshot($widgets[$id]), ['position' => $position]);
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'widget', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        foreach ($ids as $position => $id) {
            $widget = $widgets[$id];
            $widget->position = $position;
            $widget->save();
        }

        $this->auditSuccess($request, 'widget', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'widgets.index', 'widget', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'widget', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $widget = Widget::query()->find($id);

        if (! $widget) {
            return $this->reject($request, 'widget', $id, 'widget_not_found', sprintf('No widget instance with id %d.', $id), 404, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'widget', $id, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        $before = $this->snapshot($widget);

        if ($dryRun) {
            $this->auditSuccess($request, 'widget', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['deleted' => false, 'id' => $id],
            ]);
        }

        $widget->delete();

        $this->auditSuccess($request, 'widget', $id, $key, false, $before, []);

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
     * @return array<string, mixed>
     */
    protected function snapshot(Widget $widget): array
    {
        return [
            'id' => (int) $widget->getKey(),
            'theme' => $widget->theme,
            'sidebar_id' => $widget->sidebar_id,
            'widget_id' => $widget->widget_id,
            'position' => (int) $widget->position,
            'data' => $widget->data ?? [],
        ];
    }

    protected function nextPosition(string $theme, string $sidebarId): int
    {
        $max = Widget::query()
            ->where('theme', $theme)
            ->where('sidebar_id', $sidebarId)
            ->max('position');

        return $max === null ? 0 : ((int) $max) + 1;
    }

    /**
     * @return array<int, string>
     */
    protected function sidebars(): array
    {
        try {
            return array_keys(WidgetGroup::getGroups());
        } catch (Throwable) {
            return [];
        }
    }

    protected function themeName(): string
    {
        try {
            return (string) Widget::getThemeName();
        } catch (Throwable) {
            return (string) (setting('theme') ?: '');
        }
    }
}
